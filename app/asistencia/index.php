<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/menu.php';

$user = require_login();
$date = $_GET['date'] ?? today();
$message = '';
$error = '';
$settings = school_settings();
if (empty($_SESSION['attendance_schema_ready_v6'])) {
    ensure_class_schedules();
    ensure_class_makeups();
    ensure_attendance_period_shift_columns();
    ensure_attendance_location_columns();
    ensure_user_signature_column();
    ensure_level_shift_schedules();
    ensure_period_time_schedules();
    ensure_school_calendar();
    ensure_attendance_audit_logs();
    ensure_early_exit_authorizations();
    ensure_user_work_shift_column();
    ensure_teacher_free_days();
    $_SESSION['attendance_schema_ready_v6'] = true;
}
$selectedShift = $_POST['shift'] ?? $_GET['shift'] ?? DEFAULT_SHIFT;
$activePanel = $_GET['section'] ?? $_POST['section'] ?? 'asistencia';
if ($activePanel === 'contenidos' && !is_teacher($user)) {
    $activePanel = 'asistencia';
}

function level_for_user(array $user): ?array
{
    if (!$user['level_id']) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM levels WHERE id = ?');
    $stmt->execute([$user['level_id']]);
    return $stmt->fetch() ?: null;
}

function teacher_level_block_message(array $user, ?array $level): string
{
    if (!is_teacher($user) || empty($user['level_id'])) {
        return '';
    }

    if (!$level) {
        return 'No puede registrar asistencia porque su nivel asignado ya no existe en la unidad educativa.';
    }

    if ((int) ($level['active'] ?? 1) !== 1) {
        return 'No puede registrar asistencia porque pertenece al nivel ' . ($level['name'] ?? 'asignado') . ', que no esta habilitado en la unidad educativa.';
    }

    return '';
}

function can_mark_without_location(array $user): bool
{
    return ($user['role'] ?? '') === ROLE_DIRECTOR;
}

function work_shift_roles(): array
{
    return [ROLE_DIRECTOR, ROLE_SECRETARY, ROLE_PORTER];
}

function has_assigned_work_shift(array $user): bool
{
    return in_array($user['role'] ?? '', work_shift_roles(), true);
}

function assigned_work_shifts(array $user, array $settings): array
{
    $items = array_filter(explode(',', (string) ($user['work_shift'] ?? DEFAULT_SHIFT)));
    $shifts = [];
    foreach ($items as $shift) {
        if (!array_key_exists($shift, shift_labels())) {
            continue;
        }
        if ($shift === SHIFT_BTH && !school_has_bth($settings)) {
            continue;
        }
        $shifts[] = $shift;
    }

    if (!$shifts) {
        $shifts[] = DEFAULT_SHIFT;
    }

    return array_values(array_unique($shifts));
}

function assigned_work_shift(array $user, array $settings, ?string $preferredShift = null): string
{
    $shifts = assigned_work_shifts($user, $settings);
    if ($preferredShift !== null && in_array($preferredShift, $shifts, true)) {
        return $preferredShift;
    }

    return $shifts[0];
}

function automatic_work_shift_for_user(array $user, array $settings): string
{
    $shifts = assigned_work_shifts($user, $settings);
    $now = date('H:i:s');
    $fallback = $shifts[0];

    foreach ($shifts as $shift) {
        $schedule = staff_work_shift_schedule($shift);
        if (!$schedule) {
            continue;
        }

        $start = $settings['active_season'] === 'invierno' ? $schedule['winter_start'] : $schedule['normal_start'];
        $end = $settings['active_season'] === 'invierno'
            ? ($schedule['winter_end_time'] ?? $schedule['end_time'])
            : $schedule['end_time'];
        $entryWindowStart = date('H:i:s', strtotime($start . ' -' . ENTRY_WINDOW_MINUTES . ' minutes'));

        if ($now >= $entryWindowStart && $now <= $end) {
            return $shift;
        }

        if ($now >= $entryWindowStart) {
            $fallback = $shift;
        }
    }

    return $fallback;
}

function can_enable_early_exit(array $user): bool
{
    return ($user['role'] ?? '') === ROLE_DIRECTOR;
}

function early_exit_authorization(string $date, string $shift): ?array
{
    ensure_early_exit_authorizations();
    $stmt = db()->prepare(
        'SELECT a.*, u.full_name AS enabled_by_name
         FROM early_exit_authorizations a
         INNER JOIN users u ON u.id = a.enabled_by
         WHERE a.attendance_date = ? AND a.shift = ?'
    );
    $stmt->execute([$date, $shift]);

    return $stmt->fetch() ?: null;
}

function enable_early_exit(int $userId, string $date, string $shift, string $reason = ''): void
{
    ensure_early_exit_authorizations();
    $stmt = db()->prepare(
        'INSERT INTO early_exit_authorizations (attendance_date, shift, enabled_by, reason)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE enabled_by = VALUES(enabled_by), reason = VALUES(reason), enabled_at = CURRENT_TIMESTAMP'
    );
    $stmt->execute([$date, $shift, $userId, $reason !== '' ? $reason : null]);
}

function level_shift_for_user(array $user, string $shift): ?array
{
    if (!$user['level_id']) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM level_shift_schedules WHERE level_id = ? AND shift = ?');
    $stmt->execute([$user['level_id'], $shift]);
    return $stmt->fetch() ?: null;
}

function institutional_shift_schedule(string $shift): ?array
{
    $stmt = db()->prepare(
        'SELECT s.*
         FROM level_shift_schedules s
         INNER JOIN levels n ON n.id = s.level_id
         WHERE n.active = 1 AND s.shift = ?
         ORDER BY n.id
         LIMIT 1'
    );
    $stmt->execute([$shift]);

    return $stmt->fetch() ?: null;
}

function staff_work_shift_schedule(string $shift): ?array
{
    $schedule = institutional_shift_schedule($shift);
    if (!$schedule) {
        return null;
    }

    if ($shift === SHIFT_MORNING) {
        $schedule['end_time'] = '12:00:00';
        $schedule['winter_end_time'] = '12:00:00';
    }

    return $schedule;
}

function attendance_shift_for_user(array $user, string $shift): ?array
{
    if (has_assigned_work_shift($user)) {
        return staff_work_shift_schedule($shift);
    }

    return level_shift_for_user($user, $shift)
        ?: (!is_teacher($user) ? institutional_shift_schedule($shift) : null);
}

function scheduled_shifts_for_user_on_date(int $userId, string $date, array $allowedShifts): array
{
    if (!$allowedShifts) {
        return [];
    }

    $weekday = (int) date('N', strtotime($date));
    $placeholders = implode(',', array_fill(0, count($allowedShifts), '?'));
    $stmt = db()->prepare(
        "SELECT DISTINCT shift
         FROM class_schedules
         WHERE user_id = ? AND weekday = ? AND shift IN ($placeholders)
         ORDER BY " . shift_order_sql('shift')
    );
    $stmt->execute(array_merge([$userId, $weekday], $allowedShifts));

    return array_column($stmt->fetchAll(), 'shift');
}

function automatic_shift_for_user(array $user, array $settings, ?array $level, string $date): ?string
{
    if (!$user['level_id']) {
        return null;
    }

    $allowedShifts = teacher_allowed_shifts_for_date($user, $settings, $level, $date);
    $scheduledShifts = scheduled_shifts_for_user_on_date((int) $user['id'], $date, $allowedShifts);
    if (!$scheduledShifts) {
        return null;
    }
    $allowedShifts = $scheduledShifts;

    $placeholders = implode(',', array_fill(0, count($allowedShifts), '?'));
    $stmt = db()->prepare(
        "SELECT * FROM level_shift_schedules
         WHERE level_id = ? AND shift IN ($placeholders)
         ORDER BY " . shift_order_sql('shift')
    );
    $stmt->execute(array_merge([(int) $user['level_id']], $allowedShifts));
    $rows = $stmt->fetchAll();

    if (!$rows) {
        return null;
    }

    $now = date('H:i:s');
    $fallback = $rows[0]['shift'];
    foreach ($rows as $row) {
        $start = $settings['active_season'] === 'invierno' ? $row['winter_start'] : $row['normal_start'];
        $end = $settings['active_season'] === 'invierno'
            ? ($row['winter_end_time'] ?? $row['end_time'])
            : $row['end_time'];
        $entryWindowStart = date('H:i:s', strtotime($start . ' -' . ENTRY_WINDOW_MINUTES . ' minutes'));

        if ($now >= $entryWindowStart && $now <= $end) {
            return $row['shift'];
        }

        if ($now >= $entryWindowStart) {
            $fallback = $row['shift'];
        }
    }

    return $fallback;
}

function normalize_teacher_shift(array $user, array $settings, ?array $level, string $date, string $selectedShift): string
{
    if (!is_teacher($user)) {
        return $selectedShift;
    }

    $dayStatus = school_day_status($date, $settings);
    if (!empty($dayStatus['special_shift'])) {
        return (string) $dayStatus['special_shift'];
    }

    $allowedShifts = teacher_allowed_shifts_for_date($user, $settings, $level, $date);
    if (!in_array($selectedShift, $allowedShifts, true)) {
        return automatic_shift_for_user($user, $settings, $level, $date) ?? ($allowedShifts[0] ?? DEFAULT_SHIFT);
    }

    $scheduledShifts = scheduled_shifts_for_user_on_date((int) $user['id'], $date, $allowedShifts);
    if (!$scheduledShifts) {
        return $selectedShift;
    }

    if (in_array($selectedShift, $scheduledShifts, true)) {
        return $selectedShift;
    }

    return automatic_shift_for_user($user, $settings, $level, $date) ?? $scheduledShifts[0];
}

function day_record(int $userId, string $date, string $shift): ?array
{
    $stmt = db()->prepare('SELECT * FROM attendance_days WHERE user_id = ? AND attendance_date = ? AND shift = ?');
    $stmt->execute([$userId, $date, $shift]);
    return $stmt->fetch() ?: null;
}

function period_records(int $userId, string $date, string $shift): array
{
    $stmt = db()->prepare('SELECT * FROM attendance_periods WHERE user_id = ? AND attendance_date = ? AND shift = ? ORDER BY period_number');
    $stmt->execute([$userId, $date, $shift]);
    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[(int) $row['period_number']] = $row;
    }
    return $items;
}

function schedule_records(int $userId, string $date, string $shift): array
{
    $weekday = (int) date('N', strtotime($date));
    $stmt = db()->prepare('SELECT * FROM class_schedules WHERE user_id = ? AND weekday = ? AND shift = ? ORDER BY period_number');
    $stmt->execute([$userId, $weekday, $shift]);
    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        $items[(int) $row['period_number']] = $row;
    }

    return $items;
}

function teacher_attendance_window(int $userId, ?int $levelId, string $date, string $shift, string $season): ?array
{
    if (!$levelId) {
        return null;
    }

    $weekday = (int) date('N', strtotime($date));
    $stmt = db()->prepare(
        'SELECT MIN(period_number) AS first_period, MAX(period_number) AS last_period
         FROM class_schedules
         WHERE user_id = ? AND weekday = ? AND shift = ?'
    );
    $stmt->execute([$userId, $weekday, $shift]);
    $range = $stmt->fetch();

    if (!$range || !$range['first_period'] || !$range['last_period']) {
        return null;
    }

    $timeStmt = db()->prepare(
        'SELECT * FROM period_time_schedules
         WHERE level_id = ? AND shift = ? AND period_number IN (?, ?)'
    );
    $timeStmt->execute([$levelId, $shift, (int) $range['first_period'], (int) $range['last_period']]);

    $times = [];
    foreach ($timeStmt->fetchAll() as $row) {
        $times[(int) $row['period_number']] = $row;
    }

    $first = $times[(int) $range['first_period']] ?? null;
    $last = $times[(int) $range['last_period']] ?? null;

    if (!$first || !$last) {
        return null;
    }

    return [
        'entry' => $season === 'invierno' ? $first['winter_start'] : $first['normal_start'],
        'exit' => $season === 'invierno' ? $last['winter_end'] : $last['normal_end'],
        'first_period' => (int) $range['first_period'],
        'last_period' => (int) $range['last_period'],
    ];
}

function makeup_for_level(?int $levelId, string $date, string $shift): ?array
{
    if (!$levelId) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT * FROM class_makeups
         WHERE level_id = ? AND makeup_date = ? AND makeup_shift = ? AND active = 1
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$levelId, $date, $shift]);
    return $stmt->fetch() ?: null;
}

function suspensión_for(string $date, string $shift): ?array
{
    $stmt = db()->prepare(
        'SELECT * FROM class_suspensións
         WHERE original_date = ? AND original_shift = ? AND active = 1
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$date, $shift]);
    return $stmt->fetch() ?: null;
}

function level_has_makeup_on_shift(?int $levelId, string $date, string $shift): bool
{
    return makeup_for_level($levelId, $date, $shift) !== null;
}

function level_makeup_shifts_for_date(?int $levelId, string $date): array
{
    if (!$levelId) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT DISTINCT makeup_shift
         FROM class_makeups
         WHERE level_id = ? AND makeup_date = ? AND active = 1
         ORDER BY ' . shift_order_sql('makeup_shift')
    );
    $stmt->execute([$levelId, $date]);

    return array_column($stmt->fetchAll(), 'makeup_shift');
}

function teacher_allowed_shifts_for_date(array $user, array $settings, ?array $level, string $date): array
{
    $allowed = [];
    foreach ([SHIFT_MORNING, SHIFT_AFTERNOON] as $shift) {
        if (normal_shift_enabled($shift, $settings)) {
            $allowed[] = $shift;
        }
    }
    if (school_has_bth($settings) && is_secondary_level($level)) {
        $allowed[] = SHIFT_BTH;
    }

    return array_values(array_unique(array_merge(
        $allowed,
        level_makeup_shifts_for_date((int) ($user['level_id'] ?? 0), $date)
    )));
}

function can_mark_entry_now(?string $entryExpected, ?string $exitExpected): bool
{
    if (!$entryExpected) {
        return false;
    }

    $now = time();
    $entryStart = strtotime($entryExpected . ' -' . ENTRY_WINDOW_MINUTES . ' minutes');
    $entryEnd = $exitExpected ? strtotime($exitExpected) : strtotime($entryExpected . ' +4 hours');

    return $entryStart !== false && $entryEnd !== false && $now >= $entryStart && $now <= $entryEnd;
}

function expected_exit_for_user(array $user, array $settings, string $date, string $shift, array $schoolDayStatus): ?string
{
    $level = level_for_user($user);
    if (is_teacher($user)) {
        $attendanceWindow = teacher_attendance_window(
            (int) $user['id'],
            (int) ($user['level_id'] ?? 0),
            $date,
            $shift,
            $settings['active_season']
        );

        if ($attendanceWindow) {
            return $attendanceWindow['exit'];
        }
    }

    $levelShift = attendance_shift_for_user($user, $shift);
    if (!$levelShift) {
        return null;
    }

    return $settings['active_season'] === 'invierno'
        ? ($levelShift['winter_end_time'] ?? $levelShift['end_time'])
        : $levelShift['end_time'];
}

function simple_time(?string $time): string
{
    return $time ? substr($time, 0, 5) : '--';
}

function next_attendance_message(
    array $user,
    bool $attendanceBlocked,
    array $schoolDayStatus,
    string $entryValue,
    string $exitValue,
    ?string $entryExpected,
    ?string $exitExpected,
    bool $canShowEntryButton,
    bool $canShowExitButton,
    string $blockReason = ''
): string {
    if ($attendanceBlocked) {
        return $blockReason !== '' ? $blockReason : 'Hoy no hay clases.';
    }

    if (!$entryValue) {
        if (!$entryExpected) {
            return is_teacher($user)
                ? 'Hoy no tiene clases asignadas en este turno.'
                : 'No hay horario institucional configurado para este turno.';
        }
        if ($canShowEntryButton) {
            return 'Ya puede marcar entrada.';
        }
        if ($entryExpected) {
            return 'Podrá registrar su asistencia desde las ' . simple_time(date('H:i:s', strtotime($entryExpected . ' -' . ENTRY_WINDOW_MINUTES . ' minutes'))) . '.';
        }
    }

    if ($entryValue && !$exitValue) {
        if ($canShowExitButton) {
            return 'Ya puede marcar salida.';
        }
        if ($exitExpected) {
            return 'Puede marcar salida desde las ' . simple_time($exitExpected) . '.';
        }
    }

    return 'Asistencia registrada.';
}

function upcoming_makeups_for_level(?int $levelId): array
{
    if (!$levelId) {
        return [];
    }

    $stmt = db()->prepare(
        'SELECT * FROM class_makeups
         WHERE level_id = ? AND active = 1 AND makeup_date >= CURDATE()
         ORDER BY makeup_date, ' . shift_order_sql('makeup_shift') . '
         LIMIT 5'
    );
    $stmt->execute([$levelId]);

    return $stmt->fetchAll();
}

function spanish_date_label(string $date): string
{
    $months = [
        1 => 'enero',
        2 => 'febrero',
        3 => 'marzo',
        4 => 'abril',
        5 => 'mayo',
        6 => 'junio',
        7 => 'julio',
        8 => 'agosto',
        9 => 'septiembre',
        10 => 'octubre',
        11 => 'noviembre',
        12 => 'diciembre',
    ];

    $time = strtotime($date);
    if (!$time) {
        return $date;
    }

    return (int) date('j', $time) . ' de ' . $months[(int) date('n', $time)] . ' de ' . date('Y', $time);
}

function is_free_day(int $userId, string $date): bool
{
    $weekday = (int) date('N', strtotime($date));
    $stmt = db()->prepare('SELECT COUNT(*) FROM teacher_free_days WHERE user_id = ? AND weekday = ?');
    $stmt->execute([$userId, $weekday]);

    return (int) $stmt->fetchColumn() > 0;
}

function save_day(
    int $userId,
    string $date,
    string $shift,
    ?string $entry,
    ?string $exit,
    string $status,
    ?string $notes,
    ?array $entryLocation = null,
    ?array $exitLocation = null
): void
{
    $stmt = db()->prepare(
        'INSERT INTO attendance_days
         (user_id, attendance_date, shift, entry_time, exit_time, status, notes,
          entry_latitude, entry_longitude, entry_distance_meters,
          exit_latitude, exit_longitude, exit_distance_meters)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE entry_time = VALUES(entry_time), exit_time = VALUES(exit_time),
         status = VALUES(status), notes = VALUES(notes),
         entry_latitude = COALESCE(VALUES(entry_latitude), entry_latitude),
         entry_longitude = COALESCE(VALUES(entry_longitude), entry_longitude),
         entry_distance_meters = COALESCE(VALUES(entry_distance_meters), entry_distance_meters),
         exit_latitude = COALESCE(VALUES(exit_latitude), exit_latitude),
         exit_longitude = COALESCE(VALUES(exit_longitude), exit_longitude),
         exit_distance_meters = COALESCE(VALUES(exit_distance_meters), exit_distance_meters)'
    );
    $stmt->execute([
        $userId,
        $date,
        $shift,
        $entry ?: null,
        $exit ?: null,
        $status,
        $notes ?: null,
        $entryLocation['lat'] ?? null,
        $entryLocation['lng'] ?? null,
        $entryLocation['distance'] ?? null,
        $exitLocation['lat'] ?? null,
        $exitLocation['lng'] ?? null,
        $exitLocation['distance'] ?? null,
    ]);
}

function verified_location(array $settings): array
{
    if ($settings['latitude'] === null || $settings['longitude'] === null) {
        throw new RuntimeException('El director todavía no configuró la ubicación GPS del colegio.');
    }

    $lat = isset($_POST['latitude']) ? (float) $_POST['latitude'] : null;
    $lng = isset($_POST['longitude']) ? (float) $_POST['longitude'] : null;
    $accuracy = isset($_POST['accuracy']) ? (float) $_POST['accuracy'] : null;
    $locatedAt = isset($_POST['located_at']) ? (int) $_POST['located_at'] : null;

    if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        throw new RuntimeException('No se recibió la ubicación GPS. Active la ubicación del dispositivo.');
    }

    if ($locatedAt === null || abs(time() - $locatedAt) > GPS_MAX_AGE_SECONDS) {
        throw new RuntimeException('La ubicación GPS no está actualizada. Vuelva a marcar.');
    }
    $allowedRadius = max(
        SCHOOL_RADIUS_MIN_METERS,
        min(SCHOOL_RADIUS_MAX_METERS, (int) ($settings['allowed_radius_meters'] ?? SCHOOL_RADIUS_DEFAULT_METERS))
    );
    $maxAccuracy = max(GPS_MAX_ACCURACY_METERS, $allowedRadius);

    if ($accuracy !== null && $accuracy > $maxAccuracy) {
        throw new RuntimeException('La precisión del GPS es baja. Intente acercarse a una ventana o active alta precisión.');
    }
    $distance = distance_meters((float) $settings['latitude'], (float) $settings['longitude'], $lat, $lng);
    if ($distance > $allowedRadius) {
        throw new RuntimeException('Esta fuera del radio permitido del colegio. Distancia aproximada: ' . $distance . ' metros. Radio configurado: ' . $allowedRadius . ' metros.');
    }

    return ['lat' => $lat, 'lng' => $lng, 'distance' => $distance];
}

$currentLevelForShift = level_for_user($user);
$teacherLevelBlockMessage = teacher_level_block_message($user, $currentLevelForShift);
if (is_teacher($user) && $activePanel === 'asistencia') {
    $date = today();
}
$schoolDayStatus = school_day_status($date, $settings);
$settings['active_season'] = $schoolDayStatus['season'];
if (has_assigned_work_shift($user)) {
    $selectedShift = (isset($_POST['shift']) || isset($_GET['shift']))
        ? assigned_work_shift($user, $settings, $selectedShift)
        : automatic_work_shift_for_user($user, $settings);
}
if (is_teacher($user) && $teacherLevelBlockMessage === '' && $activePanel === 'asistencia' && !isset($_POST['shift'], $_GET['shift'])) {
    $selectedShift = automatic_shift_for_user($user, $settings, $currentLevelForShift, $date) ?? $selectedShift;
}
if (is_teacher($user) && $teacherLevelBlockMessage === '') {
    $selectedShift = normalize_teacher_shift($user, $settings, $currentLevelForShift, $date, $selectedShift);
}
if ($selectedShift === SHIFT_BTH && (!school_has_bth($settings) || (is_teacher($user) && !is_secondary_level($currentLevelForShift)))) {
    $selectedShift = array_key_first(normal_shift_labels($settings)) ?: DEFAULT_SHIFT;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_post_csrf();
    $action = $_POST['action'] ?? '';
    $date = $_POST['date'] ?? today();
    $selectedShift = $_POST['shift'] ?? $selectedShift;
    $schoolDayStatus = school_day_status($date, $settings);
    $settings['active_season'] = $schoolDayStatus['season'];
    if (has_assigned_work_shift($user) && $action !== 'enable_early_exit') {
        $selectedShift = assigned_work_shift($user, $settings, $selectedShift);
    }
    if (is_teacher($user) && $teacherLevelBlockMessage === '') {
        $selectedShift = normalize_teacher_shift($user, $settings, $currentLevelForShift, $date, $selectedShift);
    }
    if ($selectedShift === SHIFT_BTH && (!school_has_bth($settings) || (is_teacher($user) && !is_secondary_level($currentLevelForShift)))) {
        $selectedShift = array_key_first(normal_shift_labels($settings)) ?: DEFAULT_SHIFT;
    }
    $currentMakeup = makeup_for_level((int) ($user['level_id'] ?? 0), $date, $selectedShift);
    $earlyExitAuthorization = early_exit_authorization($date, $selectedShift);
    $currentSuspensión = suspensión_for($date, $selectedShift);

    if ($action === 'log_gps_issue' && is_teacher($user)) {
        save_attendance_audit(
            (int) $user['id'],
            $date,
            $selectedShift,
            preg_replace('/[^a-z_]/', '', $_POST['event_type'] ?? 'gps_error') ?: 'gps_error',
            trim($_POST['message'] ?? 'No se pudo verificar ubicación.'),
            isset($_POST['latitude']) && $_POST['latitude'] !== '' ? (float) $_POST['latitude'] : null,
            isset($_POST['longitude']) && $_POST['longitude'] !== '' ? (float) $_POST['longitude'] : null,
            isset($_POST['distance']) && $_POST['distance'] !== '' ? (int) $_POST['distance'] : null
        );
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'enable_early_exit') {
        if (!can_enable_early_exit($user)) {
            http_response_code(403);
            exit('Solo Dirección puede habilitar salida anticipada.');
        }

        enable_early_exit((int) $user['id'], $date, $selectedShift, trim($_POST['reason'] ?? ''));
        save_attendance_audit((int) $user['id'], $date, $selectedShift, 'salida_anticipada', 'Dirección habilitó la salida anticipada.');
        $message = 'Salida anticipada habilitada para el turno ' . shift_label($selectedShift) . '.';
        $earlyExitAuthorization = early_exit_authorization($date, $selectedShift);
    } elseif ($action !== 'upload_signature' && is_teacher($user) && $teacherLevelBlockMessage !== '') {
        save_attendance_audit((int) $user['id'], $date, $selectedShift, 'nivel_no_habilitado', $teacherLevelBlockMessage);
        $error = $teacherLevelBlockMessage;
    } elseif ($action !== 'upload_signature' && !$currentMakeup && is_teacher($user) && $schoolDayStatus['blocked']) {
        save_attendance_audit((int) $user['id'], $date, $selectedShift, 'sin_clases', $schoolDayStatus['reason'] ?: 'Hoy no hay clases.');
        $error = 'Hoy no corresponde marcar asistencia: ' . $schoolDayStatus['reason'] . '.';
    } elseif ($action === 'save_periods' && $currentSuspensión && !$currentMakeup && empty($schoolDayStatus['special_shift'])) {
        $error = 'Este turno está suspendido. Primero debe registrarse la reposición.';
    } elseif ($action !== 'upload_signature' && !$currentMakeup && is_teacher($user) && empty($schoolDayStatus['special_shift']) && is_free_day((int) $user['id'], $date)) {
        $error = 'Este día está registrado como día libre para usted.';
    } elseif ($action === 'mark_entry') {
        try {
            $location = can_mark_without_location($user) ? null : verified_location($settings);
            $date = today();
            $currentTime = date('H:i:s');
            $levelNow = attendance_shift_for_user($user, $selectedShift);
            $entryMakeup = makeup_for_level((int) ($user['level_id'] ?? 0), $date, $selectedShift);
            $expected = null;
            $entryWindowEnd = null;
            $attendanceWindow = teacher_attendance_window(
                (int) $user['id'],
                (int) ($user['level_id'] ?? 0),
                $date,
                $selectedShift,
                $settings['active_season']
            );

            if ($attendanceWindow) {
                $expected = $attendanceWindow['entry'];
                $entryWindowEnd = $attendanceWindow['exit'];
            } elseif ((!is_teacher($user) || $entryMakeup || !empty($schoolDayStatus['special_shift'])) && $levelNow) {
                $expected = $settings['active_season'] === 'invierno'
                    ? $levelNow['winter_start']
                    : $levelNow['normal_start'];
                $entryWindowEnd = $settings['active_season'] === 'invierno'
                    ? ($levelNow['winter_end_time'] ?? $levelNow['end_time'])
                    : $levelNow['end_time'];
            }

            if (!can_mark_entry_now($expected, $entryWindowEnd)) {
                save_attendance_audit((int) $user['id'], $date, $selectedShift, 'fuera_de_horario', 'Intento de entrada fuera de horario.');
                throw new RuntimeException('El registro de entrada se habilita 30 minutos antes del turno correspondiente.');
            }

            $existing = day_record((int) $user['id'], $date, $selectedShift);
            $status = ($expected && $currentTime > $expected) ? STATUS_LATE : STATUS_PRESENT;
            save_day((int) $user['id'], $date, $selectedShift, $currentTime, $existing['exit_time'] ?? null, $status, $existing['notes'] ?? null, $location, null);
            $message = can_mark_without_location($user)
                ? 'Entrada registrada sin validación GPS para Dirección.'
                : 'Entrada registrada con GPS verificado.';
        } catch (RuntimeException $exception) {
            if (str_contains($exception->getMessage(), 'GPS') || str_contains($exception->getMessage(), 'radio permitido')) {
                save_attendance_audit((int) $user['id'], $date, $selectedShift, 'gps_rechazado', $exception->getMessage());
            }
            $error = $exception->getMessage();
        }
    } elseif ($action === 'mark_exit') {
        try {
            $location = can_mark_without_location($user) ? null : verified_location($settings);
            $date = today();
            $schoolDayStatus = school_day_status($date, $settings);
            $settings['active_season'] = $schoolDayStatus['season'];
            $earlyExitAuthorization = early_exit_authorization($date, $selectedShift);
            $officialExit = expected_exit_for_user($user, $settings, $date, $selectedShift, $schoolDayStatus);
            $exitTime = $earlyExitAuthorization && $officialExit ? $officialExit : date('H:i:s');
            $existing = day_record((int) $user['id'], $date, $selectedShift);
            save_day((int) $user['id'], $date, $selectedShift, $existing['entry_time'] ?? null, $exitTime, $existing['status'] ?? STATUS_PRESENT, $existing['notes'] ?? null, null, $location);
            $message = can_mark_without_location($user)
                ? 'Salida registrada sin validación GPS para Dirección.'
                : ($earlyExitAuthorization ? 'Salida anticipada registrada con hora oficial del turno.' : 'Salida registrada con GPS verificado.');
        } catch (RuntimeException $exception) {
            if (str_contains($exception->getMessage(), 'GPS') || str_contains($exception->getMessage(), 'radio permitido')) {
                save_attendance_audit((int) $user['id'], $date, $selectedShift, 'gps_rechazado', $exception->getMessage());
            }
            $error = $exception->getMessage();
        }
    } elseif ($action === 'save_day') {
        $existing = day_record((int) $user['id'], $date, $selectedShift);
        save_day(
            (int) $user['id'],
            $date,
            $selectedShift,
            $existing['entry_time'] ?? null,
            $existing['exit_time'] ?? null,
            $_POST['status'] ?? STATUS_PRESENT,
            $_POST['notes'] ?? null
        );
        $message = 'Observación guardada.';
    } elseif ($action === 'save_periods' && is_teacher($user)) {
        $periods = $_POST['periods'] ?? [];
        $makeup = makeup_for_level((int) $user['level_id'], $date, $selectedShift);
        $contentDate = $makeup['original_date'] ?? $date;
        $contentShift = $makeup['original_shift'] ?? $selectedShift;
        $scheduleDate = $makeup['original_date'] ?? $date;
        $scheduleShift = $makeup['original_shift'] ?? $selectedShift;
        $schedule = schedule_records((int) $user['id'], $scheduleDate, $scheduleShift);
        $stmt = db()->prepare(
            'INSERT INTO attendance_periods (user_id, attendance_date, shift, period_number, course, subject, content, status, registered_at, program)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE course = VALUES(course), subject = VALUES(subject),
             content = VALUES(content), status = VALUES(status), registered_at = VALUES(registered_at),
             program = VALUES(program)'
        );

        foreach ($periods as $number => $period) {
            $periodNumber = (int) $number;
            $course = $schedule[$periodNumber]['course'] ?? '';
            $subject = $schedule[$periodNumber]['subject'] ?? '';
            $program = $schedule[$periodNumber]['program'] ?? 'Regular';
            $content = trim($period['content'] ?? '');
            $status = $content ? 'Registrado' : 'Pendiente';
            $registeredAt = $content ? date('H:i:s') : null;

            if ($content !== '' && ($course || $subject)) {
                $stmt->execute([(int) $user['id'], $contentDate, $contentShift, $periodNumber, $course, $subject, $content, $status, $registeredAt, $program]);
            }
        }

        $message = $makeup ? 'Contenidos guardados en la fecha suspendida.' : 'Contenidos guardados.';
    } elseif ($action === 'upload_signature') {
        $drawnSignature = trim((string) ($_POST['signature_data'] ?? ''));
        if ($drawnSignature !== '') {
            if (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $drawnSignature, $matches)) {
                $error = 'La firma dibujada no es valida.';
            } else {
                $binary = base64_decode($matches[1], true);
                if ($binary === false || strlen($binary) < 100) {
                    $error = 'Dibuje su firma antes de guardarla.';
                } elseif (strlen($binary) > 2 * 1024 * 1024) {
                    $error = 'La firma no debe superar 2 MB.';
                } else {
                    $uploadDir = app_root_path('uploads/firmas');
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0775, true);
                    }

                    $fileName = 'firma_' . (int) $user['id'] . '_' . bin2hex(random_bytes(12)) . '.png';
                    $target = $uploadDir . '/' . $fileName;

                    $tmpSignature = tempnam(sys_get_temp_dir(), 'firma_');
                    $savedTmp = $tmpSignature !== false && file_put_contents($tmpSignature, $binary) !== false;

                    if ($savedTmp && save_transparent_signature($tmpSignature, $target, 'image/png')) {
                        @unlink($tmpSignature);
                        $relativePath = 'uploads/firmas/' . $fileName;
                        $stmt = db()->prepare('UPDATE users SET signature_path = ? WHERE id = ?');
                        $stmt->execute([$relativePath, (int) $user['id']]);
                        $message = 'Firma guardada.';
                    } else {
                        if ($tmpSignature !== false) {
                            @unlink($tmpSignature);
                        }
                        $error = 'No se pudo guardar la firma.';
                    }
                }
            }
        } elseif (empty($_FILES['signature']['name']) || !is_uploaded_file($_FILES['signature']['tmp_name'])) {
            $error = 'Dibuje su firma o seleccione una imagen.';
        } else {
            $allowed = ['image/png', 'image/jpeg', 'image/webp'];
            $mime = mime_content_type($_FILES['signature']['tmp_name']);

            if (($_FILES['signature']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $error = 'No se pudo subir la firma.';
            } elseif ((int) ($_FILES['signature']['size'] ?? 0) > 2 * 1024 * 1024) {
                $error = 'La firma no debe superar 2 MB.';
            } elseif (!in_array($mime, $allowed, true)) {
                $error = 'La firma debe ser una imagen PNG, JPG o WEBP.';
            } else {
                $uploadDir = app_root_path('uploads/firmas');
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }

                $fileName = 'firma_' . (int) $user['id'] . '_' . bin2hex(random_bytes(12)) . '.png';
                $target = $uploadDir . '/' . $fileName;

                if (save_transparent_signature($_FILES['signature']['tmp_name'], $target, $mime)) {
                    $relativePath = 'uploads/firmas/' . $fileName;
                    $stmt = db()->prepare('UPDATE users SET signature_path = ? WHERE id = ?');
                    $stmt->execute([$relativePath, (int) $user['id']]);
                    $message = 'Firma guardada sin fondo.';
                } else {
                    $error = 'No se pudo procesar la firma.';
                }
            }
        }
    }
}

$user = require_login();
$level = level_for_user($user);
$teacherLevelBlockMessage = teacher_level_block_message($user, $level);
$schoolDayStatus = school_day_status($date, $settings);
$settings['active_season'] = $schoolDayStatus['season'];
if (has_assigned_work_shift($user)) {
    $selectedShift = (isset($_POST['shift']) || isset($_GET['shift']))
        ? assigned_work_shift($user, $settings, $selectedShift)
        : automatic_work_shift_for_user($user, $settings);
}
if (is_teacher($user) && $teacherLevelBlockMessage === '') {
    $selectedShift = normalize_teacher_shift($user, $settings, $level, $date, $selectedShift);
}
if ($selectedShift === SHIFT_BTH && (!school_has_bth($settings) || (is_teacher($user) && !is_secondary_level($level)))) {
    $selectedShift = array_key_first(normal_shift_labels($settings)) ?: DEFAULT_SHIFT;
}
$levelShift = attendance_shift_for_user($user, $selectedShift);
$day = day_record((int) $user['id'], $date, $selectedShift);
$makeup = makeup_for_level((int) ($user['level_id'] ?? 0), $date, $selectedShift);
$earlyExitAuthorization = early_exit_authorization($date, $selectedShift);
$suspensión = suspensión_for($date, $selectedShift);
$contentDate = $makeup['original_date'] ?? $date;
$contentShift = $makeup['original_shift'] ?? $selectedShift;
$scheduleDate = $makeup['original_date'] ?? $date;
$scheduleShift = $makeup['original_shift'] ?? $selectedShift;
$periods = period_records((int) $user['id'], $contentDate, $contentShift);
$schedule = schedule_records((int) $user['id'], $scheduleDate, $scheduleShift);
$attendanceWindow = is_teacher($user) && $teacherLevelBlockMessage === ''
    ? teacher_attendance_window((int) $user['id'], (int) ($user['level_id'] ?? 0), $date, $selectedShift, $settings['active_season'])
    : null;
$entryExpected = null;
if ($attendanceWindow) {
    $entryExpected = $attendanceWindow['entry'];
} elseif ((!is_teacher($user) || $makeup || !empty($schoolDayStatus['special_shift'])) && $levelShift) {
    $entryExpected = $settings['active_season'] === 'invierno'
        ? $levelShift['winter_start']
        : $levelShift['normal_start'];
}
$exitExpected = null;
if ($attendanceWindow) {
    $exitExpected = $attendanceWindow['exit'];
} elseif ((!is_teacher($user) || $makeup || !empty($schoolDayStatus['special_shift'])) && $levelShift) {
    $exitExpected = $settings['active_season'] === 'invierno'
        ? ($levelShift['winter_end_time'] ?? $levelShift['end_time'])
        : $levelShift['end_time'];
}
$entryValue = $day && $day['entry_time'] ? substr($day['entry_time'], 0, 5) : '';
$exitValue = $day && $day['exit_time'] ? substr($day['exit_time'], 0, 5) : '';
$statusValue = $day['status'] ?? (is_teacher($user) && !$makeup && !$attendanceWindow && empty($schoolDayStatus['special_shift']) ? 'Sin clase asignada' : STATUS_PRESENT);
$notesValue = $day['notes'] ?? '';
$freeDayName = 'Ninguno';
$attendanceLabel = is_director_nucleo($user) ? 'Visita' : 'Asistencia';
$allowsBth = school_has_bth($settings) && is_secondary_level($level);
$assignedWorkShifts = has_assigned_work_shift($user) ? assigned_work_shifts($user, $settings) : [];
$upcomingMakeups = is_teacher($user) && $teacherLevelBlockMessage === '' ? upcoming_makeups_for_level((int) ($user['level_id'] ?? 0)) : [];
$attendanceBlocked = is_teacher($user) && ($teacherLevelBlockMessage !== '' || (!$makeup && $schoolDayStatus['blocked']));
$canShowEntryButton = !$attendanceBlocked && !$entryValue && can_mark_entry_now($entryExpected, $exitExpected);
$canShowExitButton = !$attendanceBlocked && $entryValue && !$exitValue && $exitExpected && ($earlyExitAuthorization || date('H:i:s') >= $exitExpected);
$canSkipGps = can_mark_without_location($user);
$needsGps = !$canSkipGps && ($canShowEntryButton || $canShowExitButton);
$simpleAttendanceUi = is_teacher($user) || in_array($user['role'] ?? '', [ROLE_DIRECTOR, ROLE_SECRETARY, ROLE_PORTER], true);
$attendanceHelpMessage = $simpleAttendanceUi
    ? next_attendance_message($user, $attendanceBlocked, $schoolDayStatus, $entryValue, $exitValue, $entryExpected, $exitExpected, $canShowEntryButton, $canShowExitButton, $teacherLevelBlockMessage)
    : '';
$isAppPartial = ($_SERVER['HTTP_X_APP_PARTIAL'] ?? '') === '1';
if (!$isAppPartial):
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php render_pwa_head('Panel de asistencia'); ?>
  <link rel="stylesheet" href="styles.css?v=50">
</head>
<body class="admin-layout">
  <?php render_sidebar($user, $activePanel, '', $selectedShift); ?>

  <div class="admin-content">
    <header class="app-header admin-topbar">
      <div>
        <p class="eyebrow"><?= e(role_label($user['role'])) ?></p>
        <h1><?= e($user['full_name']) ?></h1>
      </div>
    </header>

<?php endif; ?>
    <main
      data-page="dashboard"
      data-gps-lat="<?= $settings['latitude'] !== null ? e((string) (float) $settings['latitude']) : '' ?>"
      data-gps-lng="<?= $settings['longitude'] !== null ? e((string) (float) $settings['longitude']) : '' ?>"
      data-gps-radius="<?= (int) $settings['allowed_radius_meters'] ?>"
      data-gps-max-accuracy="<?= max(GPS_MAX_ACCURACY_METERS, (int) $settings['allowed_radius_meters']) ?>"
      data-gps-timeout="<?= GPS_TIMEOUT_MS ?>"
      data-gps-maximum-age="<?= GPS_MAXIMUM_AGE_MS ?>"
      data-needs-gps="<?= $needsGps ? '1' : '0' ?>"
      data-audit-csrf="<?= e(csrf_token()) ?>"
      data-audit-date="<?= e($date) ?>"
      data-audit-shift="<?= e($selectedShift) ?>"
    >
    <?php if ($message): ?><p class="success"><?= e($message) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if (!$attendanceBlocked && $settings['active_season'] === 'invierno'): ?>
      <p class="success">Horario de invierno activo para la fecha <?= e(spanish_date_label($date)) ?>.</p>
    <?php endif; ?>

    <?php if ($upcomingMakeups): ?>
      <section class="makeup-actions" aria-label="Reposiciones programadas">
        <?php foreach ($upcomingMakeups as $item): ?>
          <article class="makeup-card">
            <div>
              <strong>Reposici&oacute;n de clases</strong>
              <span>Clase no pasada: <?= e(spanish_date_label($item['original_date'])) ?> - <?= e(shift_label($item['original_shift'])) ?></span>
              <small>Debe registrar contenido el <?= e(spanish_date_label($item['makeup_date'])) ?> en el turno <?= e(shift_label($item['makeup_shift'])) ?>.</small>
            </div>
            <a class="button-link makeup-button" href="dashboard.php?section=contenidos&date=<?= e($item['makeup_date']) ?>&shift=<?= e($item['makeup_shift']) ?>">
              Reposici&oacute;n de clases: <?= e(spanish_date_label($item['original_date'])) ?>
            </a>
          </article>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <section class="panel app-section <?= $activePanel === 'asistencia' ? 'is-active' : '' ?>">
      <h2><?= e(is_director_nucleo($user) ? 'Registro de visita' : 'Registro diario') ?></h2>
      <?php if ($simpleAttendanceUi): ?>
        <div class="mobile-attendance-card">
          <div>
            <span><?= e(strtoupper(shift_label($selectedShift))) ?></span>
            <strong><?= e($attendanceHelpMessage ?: 'Registro diario') ?></strong>
          </div>
          <small><?= e(simple_time($entryExpected)) ?> - <?= e(simple_time($exitExpected)) ?></small>
        </div>
        <div class="auto-attendance-summary">
          <div>
            <span>Hoy</span>
            <strong><?= e(spanish_date_label($date)) ?></strong>
          </div>
          <div>
            <span>Turno</span>
            <strong><?= e(shift_label($selectedShift)) ?></strong>
          </div>
          <div>
            <span>Horario</span>
            <strong><?= e($entryExpected ? substr($entryExpected, 0, 5) : '--') ?> - <?= e($exitExpected ? substr($exitExpected, 0, 5) : '--') ?></strong>
          </div>
        </div>
        <?php if ($attendanceWindow): ?>
          <p class="small-note">Seg&uacute;n su carga horaria: periodo <?= (int) $attendanceWindow['first_period'] ?> al <?= (int) $attendanceWindow['last_period'] ?>.</p>
        <?php elseif (!empty($schoolDayStatus['special_shift'])): ?>
          <p class="small-note">D&iacute;a especial programado por Direcci&oacute;n para todos los docentes en el turno <?= e(shift_label($selectedShift)) ?>.</p>
        <?php endif; ?>
        <?php if ($attendanceHelpMessage): ?>
          <p class="<?= $attendanceBlocked ? 'alert' : 'success' ?>"><?= e($attendanceHelpMessage) ?></p>
        <?php endif; ?>
        <?php if (!is_teacher($user) && count($assignedWorkShifts) > 1): ?>
          <form method="get" class="controls compact staff-shift-picker">
            <input type="hidden" name="section" value="asistencia">
            <label>
              Turno
              <select name="shift">
                <?php foreach ($assignedWorkShifts as $shiftValue): ?>
                  <option value="<?= e($shiftValue) ?>" <?= $selectedShift === $shiftValue ? 'selected' : '' ?>><?= e(shift_label($shiftValue)) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button class="primary" type="submit">Ver turno</button>
          </form>
        <?php endif; ?>
      <?php else: ?>
      <form method="get" class="controls compact">
        <input type="hidden" name="section" value="asistencia">
        <label>
          Fecha
          <input type="date" name="date" value="<?= e($date) ?>">
        </label>
        <label>
          Turno
          <?php if (has_assigned_work_shift($user)): ?>
            <?php if (count($assignedWorkShifts) > 1): ?>
              <select name="shift">
                <?php foreach ($assignedWorkShifts as $shiftValue): ?>
                  <option value="<?= e($shiftValue) ?>" <?= $selectedShift === $shiftValue ? 'selected' : '' ?>><?= e(shift_label($shiftValue)) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
              <input value="<?= e(shift_label($selectedShift)) ?>" readonly>
            <?php endif; ?>
          <?php else: ?>
            <select name="shift">
              <?php foreach (normal_shift_labels($settings) as $shiftValue => $shiftName): ?>
                <?php if ($shiftValue !== SHIFT_BTH || $allowsBth): ?>
                  <option value="<?= e($shiftValue) ?>" <?= $selectedShift === $shiftValue ? 'selected' : '' ?>><?= e($shiftValue === SHIFT_BTH ? bth_label($settings) : $shiftName) ?></option>
                <?php endif; ?>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
        </label>
        <button class="primary" type="submit">Ver turno</button>
      </form>
      <?php endif; ?>
      <?php if (can_enable_early_exit($user)): ?>
        <?php if ($earlyExitAuthorization): ?>
          <p class="success">Salida anticipada habilitada para el turno <?= e(shift_label($selectedShift)) ?> por <?= e($earlyExitAuthorization['enabled_by_name']) ?>.</p>
        <?php else: ?>
          <form method="post" class="controls compact early-exit-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="enable_early_exit">
            <input type="hidden" name="section" value="asistencia">
            <input type="hidden" name="date" value="<?= e($date) ?>">
            <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
            <label>
              Motivo
              <input name="reason" placeholder="Festividad, clima u otro motivo">
            </label>
            <button class="primary" type="submit">Habilitar salida</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($needsGps): ?>
        <p class="gps-status" id="gpsStatus">Verificando ubicación GPS...</p>
      <?php endif; ?>
      <div class="mark-actions">
        <?php if ($canShowEntryButton): ?>
          <form method="post" class="<?= $canSkipGps ? '' : 'gps-form' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_entry">
            <input type="hidden" name="section" value="asistencia">
            <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
            <input type="hidden" name="date" value="<?= e(today()) ?>">
            <input type="hidden" name="latitude">
            <input type="hidden" name="longitude">
            <input type="hidden" name="accuracy">
            <input type="hidden" name="located_at">
            <button class="primary <?= $canSkipGps ? '' : 'gps-button' ?>" type="submit" <?= $canSkipGps ? '' : 'disabled' ?>>Marcar entrada ahora</button>
          </form>
        <?php elseif (is_teacher($user) && !$entryValue && !$attendanceBlocked): ?>
          <button class="primary" type="button" disabled>Marcar entrada ahora</button>
        <?php endif; ?>
        <?php if ($canShowExitButton): ?>
          <form method="post" class="<?= $canSkipGps ? '' : 'gps-form' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="mark_exit">
            <input type="hidden" name="section" value="asistencia">
            <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
            <input type="hidden" name="date" value="<?= e(today()) ?>">
            <input type="hidden" name="latitude">
            <input type="hidden" name="longitude">
            <input type="hidden" name="accuracy">
            <input type="hidden" name="located_at">
            <button class="primary <?= $canSkipGps ? '' : 'gps-button' ?>" type="submit" <?= $canSkipGps ? '' : 'disabled' ?>>Marcar salida ahora</button>
          </form>
        <?php elseif ($entryValue && !$exitValue): ?>
          <button class="primary" type="button" disabled>Marcar salida ahora</button>
          <p class="small-note">La salida se habilitará desde las <?= e($exitExpected ? substr($exitExpected, 0, 5) : '--') ?>.</p>
        <?php endif; ?>
      </div>
      <?php if ($simpleAttendanceUi): ?>
        <div class="attendance-readonly-grid">
          <div>
            <span>Fecha</span>
            <strong><?= e(spanish_date_label($date)) ?></strong>
          </div>
          <div>
            <span>Entrada</span>
            <strong><?= e($entryValue ?: 'Sin marcar') ?></strong>
          </div>
          <div>
            <span>Salida</span>
            <strong><?= e($exitValue ?: 'Sin marcar') ?></strong>
          </div>
          <div>
            <span>Estado</span>
            <strong><?= e($statusValue) ?></strong>
          </div>
        </div>
      <?php else: ?>
        <form method="post" class="form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_day">
          <input type="hidden" name="section" value="asistencia">
          <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
          <label>
            Fecha
            <input type="date" name="date" value="<?= e($date) ?>" required>
          </label>
          <label>
            Entrada registrada
            <input type="text" value="<?= e($entryValue ?: 'Sin marcar') ?>" readonly>
          </label>
          <label>
            Salida registrada
            <input type="text" value="<?= e($exitValue ?: 'Sin marcar') ?>" readonly>
          </label>
          <label>
            Estado
            <select name="status">
              <?php foreach (attendance_statuses() as $status): ?>
                <option <?= $statusValue === $status ? 'selected' : '' ?>><?= e($status) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            Observación
            <input name="notes" value="<?= e($notesValue) ?>">
          </label>
          <button class="primary" type="submit">Guardar</button>
        </form>
      <?php endif; ?>
    </section>

    <section class="panel app-section <?= $activePanel === 'firma' ? 'is-active' : '' ?>">
      <h2>Mi firma</h2>
      <form method="post" enctype="multipart/form-data" class="signature-form" id="signatureForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload_signature">
        <input type="hidden" name="section" value="firma">
        <input type="hidden" name="signature_data" id="signatureData">
        <div class="signature-pad" id="signaturePad">
          <canvas id="signatureCanvas" width="900" height="260" aria-label="Cuadro para firmar"></canvas>
        </div>
        <div class="signature-actions">
          <button class="secondary" type="button" id="clearSignature">Limpiar</button>
          <button class="primary" type="submit">Guardar firma</button>
        </div>
        <details class="signature-fallback">
          <summary>Subir imagen de firma</summary>
          <label>
            Imagen
            <input type="file" name="signature" accept="image/png,image/jpeg,image/webp">
          </label>
        </details>
      </form>
      <?php if (!empty($user['signature_path'])): ?>
        <div class="signature-preview">
          <img src="<?= e($user['signature_path']) ?>" alt="Firma guardada">
          <span>Firma guardada</span>
        </div>
      <?php endif; ?>
    </section>

    <?php if (is_teacher($user) && $level): ?>
      <section class="panel app-section <?= $activePanel === 'contenidos' ? 'is-active' : '' ?>">
        <h2>Mis contenidos del día</h2>
        <?php if ($makeup): ?>
          <p class="success">
            Reposición: hoy recupera la clase suspendida del <?= e($makeup['original_date']) ?>
            (<?= e(shift_label($makeup['original_shift'])) ?>). El contenido se guardará con esa fecha.
          </p>
        <?php elseif ($suspensión): ?>
          <p class="alert">
            Este turno está suspendido para todos los niveles. El contenido se habilitará cuando dirección registre la reposición.
          </p>
        <?php endif; ?>
        <form method="get" class="controls compact">
          <input type="hidden" name="section" value="contenidos">
          <label>
            Fecha
            <input type="date" name="date" value="<?= e($date) ?>">
          </label>
          <?php if (is_teacher($user)): ?>
            <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
            <label>
              Turno
              <input value="<?= e(shift_label($selectedShift)) ?>" readonly>
            </label>
          <?php else: ?>
            <label>
              Turno
              <select name="shift">
                <?php foreach (normal_shift_labels($settings) as $shiftValue => $shiftName): ?>
                  <?php if ($shiftValue !== SHIFT_BTH || $allowsBth): ?>
                    <option value="<?= e($shiftValue) ?>" <?= $selectedShift === $shiftValue ? 'selected' : '' ?>><?= e($shiftValue === SHIFT_BTH ? bth_label($settings) : $shiftName) ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </select>
            </label>
          <?php endif; ?>
          <button class="primary" type="submit">Ver horario</button>
        </form>
        <?php if ((!$suspensión || $makeup) && !$attendanceBlocked && (!is_teacher($user) || $attendanceWindow || $makeup)): ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_periods">
          <input type="hidden" name="section" value="contenidos">
          <input type="hidden" name="date" value="<?= e($date) ?>">
          <input type="hidden" name="shift" value="<?= e($selectedShift) ?>">
          <input type="hidden" name="content_date" value="<?= e($contentDate) ?>">
          <input type="hidden" name="content_shift" value="<?= e($contentShift) ?>">
          <div class="period-grid">
            <?php for ($i = 1; $i <= period_count_for_shift($levelShift, $level, $selectedShift); $i++): $period = $periods[$i] ?? []; ?>
              <?php $assigned = $schedule[$i] ?? null; ?>
              <article class="period-card">
                <h3><?= e((string) $i) ?>. periodo</h3>
                <label>
                  Curso
                  <input value="<?= e($assigned['course'] ?? 'Sin clase asignada') ?>" readonly>
                </label>
                <label>
                  Materia
                  <input value="<?= e($assigned['subject'] ?? 'Sin materia asignada') ?>" readonly>
                </label>
                <label>
                  Programa
                  <input value="<?= e($assigned['program'] ?? '--') ?>" readonly>
                </label>
                <label>
                  Contenido avanzado
                  <input name="periods[<?= $i ?>][content]" value="<?= e($period['content'] ?? '') ?>" <?= $assigned ? '' : 'readonly' ?>>
                </label>
                <label>
                  Hora registrada
                  <input type="text" value="<?= e(isset($period['registered_at']) ? substr($period['registered_at'], 0, 5) : 'Sin registrar') ?>" readonly>
                </label>
              </article>
            <?php endfor; ?>
          </div>
          <button class="primary top-space" type="submit">Guardar contenidos</button>
        </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    </main>
<?php if ($isAppPartial) exit; ?>
  </div>
  <script>
const schoolLocation = {
      lat: <?= $settings['latitude'] !== null ? (float) $settings['latitude'] : 'null' ?>,
      lng: <?= $settings['longitude'] !== null ? (float) $settings['longitude'] : 'null' ?>,
      radius: <?= (int) $settings['allowed_radius_meters'] ?>,
      maxAccuracy: <?= max(GPS_MAX_ACCURACY_METERS, (int) $settings['allowed_radius_meters']) ?>,
      timeout: <?= GPS_TIMEOUT_MS ?>,
      maximumAge: <?= GPS_MAXIMUM_AGE_MS ?>
    };
    const gpsStatus = document.querySelector('#gpsStatus');
    const gpsButtons = document.querySelectorAll('.gps-button');
    const gpsForms = document.querySelectorAll('.gps-form');
    const needsGps = <?= $needsGps ? 'true' : 'false' ?>;
    const auditBase = {
      csrf_token: '<?= e(csrf_token()) ?>',
      section: 'asistencia',
      action: 'log_gps_issue',
      date: '<?= e($date) ?>',
      shift: '<?= e($selectedShift) ?>'
    };

    function distanceMeters(lat1, lon1, lat2, lon2) {
      const radius = 6371000;
      const toRad = value => value * Math.PI / 180;
      const dLat = toRad(lat2 - lat1);
      const dLon = toRad(lon2 - lon1);
      const a = Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
        Math.sin(dLon / 2) ** 2;
      return Math.round(radius * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
    }

    function lockGps(message) {
      if (!gpsStatus) return;
      gpsStatus.textContent = message;
      gpsStatus.className = 'gps-status gps-denied';
      gpsButtons.forEach(button => button.disabled = true);
    }

    function logGpsIssue(eventType, message, details = {}) {
      const body = new FormData();
      Object.entries({ ...auditBase, event_type: eventType, message, ...details }).forEach(([key, value]) => {
        if (value !== undefined && value !== null) body.append(key, value);
      });
      fetch('dashboard.php', { method: 'POST', body, credentials: 'same-origin' }).catch(() => {});
    }

    function unlockGps(position) {
      if (!gpsStatus) return false;
      const lat = position.coords.latitude;
      const lng = position.coords.longitude;
      const accuracy = position.coords.accuracy || 0;
      const locatedAt = Math.floor(Date.now() / 1000);
      const distance = distanceMeters(schoolLocation.lat, schoolLocation.lng, lat, lng);

      if (accuracy > schoolLocation.maxAccuracy) {
        const message = `La precisión del GPS es baja (${Math.round(accuracy)} m). Intente nuevamente.`;
        lockGps(message);
        logGpsIssue('gps_baja_precision', message, { latitude: lat, longitude: lng, distance });
        gpsButtons.forEach(button => button.disabled = false);
        return false;
      }

      if (distance > schoolLocation.radius) {
        const message = `Fuera del colegio. Distancia aproximada: ${distance} m.`;
        gpsStatus.textContent = `${message} Radio configurado: ${schoolLocation.radius} m.`;
        gpsStatus.className = 'gps-status gps-ok';
        logGpsIssue('gps_distancia_cliente', message, { latitude: lat, longitude: lng, distance });
      } else {

      gpsStatus.textContent = `Ubicación verificada. Distancia aproximada: ${distance} m.`;
      gpsStatus.className = 'gps-status gps-ok';
      }
      gpsForms.forEach(form => {
        form.querySelector('[name="latitude"]').value = lat;
        form.querySelector('[name="longitude"]').value = lng;
        form.querySelector('[name="accuracy"]').value = accuracy;
        form.querySelector('[name="located_at"]').value = locatedAt;
      });
      gpsButtons.forEach(button => button.disabled = false);
      return true;
    }

    gpsForms.forEach(form => {
      form.addEventListener('submit', event => {
        if (form.dataset.gpsFresh === '1') return;
        event.preventDefault();
        const button = form.querySelector('.gps-button');
        if (button) {
          button.dataset.originalText = button.dataset.originalText || button.textContent;
          button.disabled = true;
          button.textContent = 'Verificando ubicación...';
        }
        navigator.geolocation.getCurrentPosition(position => {
          if (unlockGps(position)) {
            form.dataset.gpsFresh = '1';
            form.requestSubmit();
            return;
          }
          if (button) button.textContent = button.dataset.originalText;
        }, () => {
          const message = 'No se pudo obtener ubicación actual. Active el GPS e intente nuevamente.';
          lockGps(message);
          logGpsIssue('sin_permiso_gps', message);
          if (button) button.textContent = button.dataset.originalText;
        }, { enableHighAccuracy: true, timeout: schoolLocation.timeout, maximumAge: schoolLocation.maximumAge });
      });
    });

    if (!needsGps) {
      gpsButtons.forEach(button => button.disabled = true);
    } else if (!schoolLocation.lat || !schoolLocation.lng) {
      const message = 'El director debe configurar la ubicación GPS del colegio.';
      lockGps(message);
      logGpsIssue('gps_no_configurado', message);
    } else if (!navigator.geolocation) {
      const message = 'Este navegador no permite obtener ubicación GPS.';
      lockGps(message);
      logGpsIssue('sin_gps', message);
    } else {
      navigator.geolocation.getCurrentPosition(unlockGps, () => {
        const message = 'Active el permiso de ubicación para registrar asistencia.';
        lockGps(message);
        logGpsIssue('sin_permiso_gps', message);
      }, { enableHighAccuracy: true, timeout: schoolLocation.timeout, maximumAge: schoolLocation.maximumAge });
    }
  </script>
  <?php render_app_config_script(); ?>
  <script src="admin.js?v=20"></script>
  <script src="pwa.js?v=1"></script>
<?php render_sidebar_script(); ?>
</body>
</html>


