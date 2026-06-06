<?php
declare(strict_types=1);

date_default_timezone_set('America/La_Paz');

const DB_HOST = '127.0.0.1';
const DB_NAME = 'asistencia_personal';
const DB_USER = 'root';
const DB_PASS = '';

const ROLE_ADMIN = 'Administrador';
const ROLE_DIRECTOR = 'Director';
const ROLE_SECRETARY = 'Secretaria';
const ROLE_PORTER = 'Portera';
const ROLE_DIRECTOR_NUCLEO = 'DirectorNúcleo';
const ROLE_TEACHER = 'Docente';

const SHIFT_MORNING = 'manana';
const SHIFT_AFTERNOON = 'tarde';
const SHIFT_BTH = 'bth';

const PROGRAM_REGULAR = 'Regular';
const PROGRAM_BTH = 'BTH';
const BTH_SHIFT_LABEL = 'Tarde - BTH';

const DEFAULT_SHIFT = SHIFT_MORNING;
const DEFAULT_PERIOD_COUNT = 6;
const MAX_PERIOD_COUNT = 12;
const ENTRY_WINDOW_MINUTES = 30;

const GPS_TIMEOUT_MS = 12000;
const GPS_MAXIMUM_AGE_MS = 0;
const GPS_MAX_ACCURACY_METERS = 100;
const GPS_MAX_AGE_SECONDS = 90;
const SCHOOL_RADIUS_MIN_METERS = 20;
const SCHOOL_RADIUS_MAX_METERS = 1000;
const SCHOOL_RADIUS_DEFAULT_METERS = 100;

const STATUS_PRESENT = 'Presente';
const STATUS_LATE = 'Tarde';
const STATUS_ABSENT = 'Falta';
const STATUS_PERMISSION = 'Permiso';
const STATUS_LICENSE = 'Licencia';
const STATUS_COMMISSION = 'Comisión';

function app_roles(): array
{
    return [
        ROLE_ADMIN => 'Administrador',
        ROLE_DIRECTOR => 'Director',
        ROLE_SECRETARY => 'Secretaría',
        ROLE_PORTER => 'Portera',
        ROLE_DIRECTOR_NUCLEO => 'Director de núcleo',
        ROLE_TEACHER => 'Docente',
    ];
}

function admin_roles(): array
{
    return [ROLE_ADMIN, ROLE_DIRECTOR];
}

function printable_roles(): array
{
    return [ROLE_DIRECTOR, ROLE_SECRETARY, ROLE_ADMIN];
}

function staff_role_order(): array
{
    return [ROLE_ADMIN, ROLE_DIRECTOR, ROLE_SECRETARY, ROLE_PORTER, ROLE_DIRECTOR_NUCLEO, ROLE_TEACHER];
}

function role_order_sql(string $column): string
{
    return 'FIELD(' . $column . ', ' . implode(', ', array_map(fn(string $role): string => db()->quote($role), staff_role_order())) . ')';
}

function role_label(string $role): string
{
    return app_roles()[$role] ?? $role;
}

function is_teacher(array $user): bool
{
    return ($user['role'] ?? null) === ROLE_TEACHER;
}

function is_director_nucleo(array $user): bool
{
    return ($user['role'] ?? null) === ROLE_DIRECTOR_NUCLEO;
}

function is_admin_user(array $user): bool
{
    return in_array($user['role'] ?? '', admin_roles(), true);
}

function can_manage_schedules(array $user): bool
{
    return is_admin_user($user)
        || ($user['role'] ?? null) === ROLE_SECRETARY
        || (is_teacher($user) && teacher_schedule_edit_enabled());
}

function admin_sections_for_user(array $user): array
{
    if (is_admin_user($user)) {
        return admin_sections();
    }

    if (($user['role'] ?? null) === ROLE_SECRETARY) {
        return ['calendario', 'horarios', 'carga'];
    }

    if (is_teacher($user) && teacher_schedule_edit_enabled()) {
        return ['carga'];
    }

    return [];
}

function can_access_admin_section(array $user, string $section): bool
{
    return in_array($section, admin_sections_for_user($user), true);
}

function shift_order(): array
{
    return [SHIFT_MORNING, SHIFT_AFTERNOON, SHIFT_BTH];
}

function shift_order_sql(string $column): string
{
    return 'FIELD(' . $column . ', ' . implode(', ', array_map(fn(string $shift): string => db()->quote($shift), shift_order())) . ')';
}

function shift_labels(): array
{
    return [
        SHIFT_MORNING => 'Mañana',
        SHIFT_AFTERNOON => 'Tarde',
        SHIFT_BTH => BTH_SHIFT_LABEL,
    ];
}

function weekday_labels(): array
{
    return [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes'];
}

function admin_sections(): array
{
    return ['director', 'diseno', 'calendario', 'horarios', 'personal', 'carga', 'reposiciones'];
}

function attendance_statuses(): array
{
    return [STATUS_PRESENT, STATUS_LATE, STATUS_ABSENT, STATUS_PERMISSION, STATUS_LICENSE, STATUS_COMMISSION];
}

function app_client_config(): array
{
    return [
        'gpsTimeout' => GPS_TIMEOUT_MS,
        'gpsMaximumAge' => GPS_MAXIMUM_AGE_MS,
        'shiftBth' => SHIFT_BTH,
        'programRegular' => PROGRAM_REGULAR,
        'programBth' => PROGRAM_BTH,
    ];
}

function render_app_config_script(): void
{
    echo '<script>window.APP_CONFIG = ' . json_encode(app_client_config(), JSON_UNESCAPED_UNICODE) . ';</script>';
}

function render_pwa_head(string $title): void
{
    $settings = school_settings();
    $favicon = !empty($settings['logo_path']) ? $settings['logo_path'] : 'assets/pwa-icon.svg';
    $appTitle = trim((string) ($settings['school_name'] ?? 'Asistencia'));
    ?>
  <title><?= e($title . ' - ' . $appTitle) ?></title>
  <meta name="theme-color" content="#4f46e5">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= e($appTitle) ?>">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="manifest" href="app.webmanifest">
  <link rel="icon" href="<?= e($favicon) ?>">
  <link rel="apple-touch-icon" href="<?= e($favicon) ?>">
    <?php
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function today(): string
{
    return date('Y-m-d');
}

function app_root_path(string $path = ''): string
{
    $root = dirname(__DIR__, 2);

    return $path === '' ? $root : $root . '/' . ltrim($path, '/\\');
}

function ensure_school_settings(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS school_settings (
            id TINYINT PRIMARY KEY,
            school_name VARCHAR(180) NOT NULL DEFAULT 'UNIDAD EDUCATIVA PLENA \"NUEVA ESPERANZA\"',
            logo_path VARCHAR(255) NULL,
            color_primary VARCHAR(7) NOT NULL DEFAULT '#1f4d8f',
            color_secondary VARCHAR(7) NOT NULL DEFAULT '#173b70',
            color_accent VARCHAR(7) NOT NULL DEFAULT '#d20f16',
            active_season VARCHAR(20) NOT NULL DEFAULT 'normal',
            normal_morning_enabled TINYINT NOT NULL DEFAULT 1,
            normal_afternoon_enabled TINYINT NOT NULL DEFAULT 0,
            has_bth TINYINT NOT NULL DEFAULT 1,
            bth_label VARCHAR(80) NOT NULL DEFAULT 'BTH',
            teacher_schedule_edit_enabled TINYINT NOT NULL DEFAULT 0,
            latitude DECIMAL(10, 7) NULL,
            longitude DECIMAL(10, 7) NULL,
            allowed_radius_meters INT NOT NULL DEFAULT 100
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    foreach ([
        "ALTER TABLE school_settings ADD latitude DECIMAL(10, 7) NULL",
        "ALTER TABLE school_settings ADD longitude DECIMAL(10, 7) NULL",
        'ALTER TABLE school_settings ADD allowed_radius_meters INT NOT NULL DEFAULT ' . SCHOOL_RADIUS_DEFAULT_METERS,
        "ALTER TABLE school_settings ADD normal_morning_enabled TINYINT NOT NULL DEFAULT 1",
        "ALTER TABLE school_settings ADD normal_afternoon_enabled TINYINT NOT NULL DEFAULT 0",
        "ALTER TABLE school_settings ADD has_bth TINYINT NOT NULL DEFAULT 1",
        "ALTER TABLE school_settings ADD bth_label VARCHAR(80) NOT NULL DEFAULT 'BTH'",
        "ALTER TABLE school_settings ADD teacher_schedule_edit_enabled TINYINT NOT NULL DEFAULT 0",
    ] as $sql) {
        try {
            db()->exec($sql);
        } catch (Throwable $ignored) {
        }
    }

    db()->exec("
        INSERT IGNORE INTO school_settings
        (id, school_name, color_primary, color_secondary, color_accent, active_season)
        VALUES (1, 'UNIDAD EDUCATIVA PLENA \"NUEVA ESPERANZA\"', '#1f4d8f', '#173b70', '#d20f16', 'normal')
    ");
}

function school_settings(): array
{
    ensure_school_settings();
    $settings = db()->query('SELECT * FROM school_settings WHERE id = 1')->fetch();

    return $settings ?: [
        'school_name' => 'UNIDAD EDUCATIVA PLENA "NUEVA ESPERANZA"',
        'logo_path' => null,
        'color_primary' => '#1f4d8f',
        'color_secondary' => '#173b70',
        'color_accent' => '#d20f16',
        'active_season' => 'normal',
        'normal_morning_enabled' => 1,
        'normal_afternoon_enabled' => 0,
        'has_bth' => 1,
        'bth_label' => 'BTH',
        'teacher_schedule_edit_enabled' => 0,
        'latitude' => null,
        'longitude' => null,
        'allowed_radius_meters' => SCHOOL_RADIUS_DEFAULT_METERS,
    ];
}

function teacher_schedule_edit_enabled(?array $settings = null): bool
{
    $settings ??= school_settings();

    return (int) ($settings['teacher_schedule_edit_enabled'] ?? 0) === 1;
}

function ensure_school_calendar(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS school_calendar (
            id INT AUTO_INCREMENT PRIMARY KEY,
            year SMALLINT NOT NULL,
            event_type VARCHAR(30) NOT NULL,
            event_shift VARCHAR(20) NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            note VARCHAR(255) NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_calendar_dates (active, start_date, end_date),
            INDEX idx_calendar_year (year)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    try {
        db()->exec('ALTER TABLE school_calendar ADD event_shift VARCHAR(20) NULL AFTER event_type');
    } catch (Throwable $ignored) {
    }
}

function ensure_attendance_audit_logs(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS attendance_audit_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            attendance_date DATE NOT NULL,
            shift VARCHAR(20) NOT NULL,
            event_type VARCHAR(40) NOT NULL,
            message VARCHAR(255) NOT NULL,
            latitude DECIMAL(10, 7) NULL,
            longitude DECIMAL(10, 7) NULL,
            distance_meters INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_audit_date (attendance_date, shift),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function ensure_early_exit_authorizations(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS early_exit_authorizations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            attendance_date DATE NOT NULL,
            shift VARCHAR(20) NOT NULL,
            enabled_by INT NOT NULL,
            reason VARCHAR(255) NULL,
            enabled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_early_exit (attendance_date, shift),
            INDEX idx_early_exit_date (attendance_date, shift),
            FOREIGN KEY (enabled_by) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function save_attendance_audit(
    int $userId,
    string $date,
    string $shift,
    string $eventType,
    string $message,
    ?float $latitude = null,
    ?float $longitude = null,
    ?int $distance = null
): void {
    ensure_attendance_audit_logs();
    $stmt = db()->prepare(
        'INSERT INTO attendance_audit_logs
         (user_id, attendance_date, shift, event_type, message, latitude, longitude, distance_meters)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $date, $shift, $eventType, $message, $latitude, $longitude, $distance]);
}

function calendar_event_types(): array
{
    return [
        'winter_schedule' => 'Horario de invierno',
        'winter_break' => 'Vacacion de invierno',
        'holiday' => 'Feriado o suspensión',
        'special_workday' => 'Día habilitado especial',
    ];
}

function calendar_events_for_date(string $date): array
{
    ensure_school_calendar();
    $stmt = db()->prepare(
        'SELECT * FROM school_calendar
         WHERE active = 1 AND start_date <= ? AND end_date >= ?
         ORDER BY FIELD(event_type, "special_workday", "winter_break", "holiday", "winter_schedule"), start_date DESC'
    );
    $stmt->execute([$date, $date]);

    return $stmt->fetchAll();
}

function school_day_status(string $date, ?array $settings = null): array
{
    $settings ??= school_settings();
    $events = calendar_events_for_date($date);
    $season = 'normal';
    $blocked = false;
    $reason = '';
    $specialReason = '';
    $specialShift = null;

    foreach ($events as $event) {
        if ($event['event_type'] === 'winter_schedule') {
            $season = 'invierno';
        }
    }

    foreach ($events as $event) {
        if (in_array($event['event_type'], ['winter_break', 'holiday'], true)) {
            $blocked = true;
            $reason = $event['note'] ?: (calendar_event_types()[$event['event_type']] ?? 'Sin clases');
        }
        if ($event['event_type'] === 'special_workday') {
            $specialReason = $event['note'] ?: 'Día habilitado especial';
            $specialShift = $event['event_shift'] ?: null;
        }
    }

    if ($specialReason !== '') {
        $blocked = false;
        $reason = $specialReason;
    }

    return [
        'season' => $season === 'invierno' ? 'invierno' : 'normal',
        'blocked' => $blocked,
        'reason' => $reason,
        'special_shift' => $specialShift,
        'events' => $events,
    ];
}

function ensure_levels_flags(): void
{
    try {
        db()->exec('ALTER TABLE levels ADD active TINYINT NOT NULL DEFAULT 1');
    } catch (Throwable $ignored) {
    }
    try {
        db()->exec('ALTER TABLE levels ADD period_count TINYINT NOT NULL DEFAULT 6');
    } catch (Throwable $ignored) {
    }

    foreach ([
        'Inicial' => 'Inicial En Familia Comunitaria',
        'Primaria' => 'Primaria Comunitaria Vocacional',
        'Secundaria' => 'Secundaria Comunitaria Productiva',
    ] as $shortName => $fullName) {
        try {
            $stmt = db()->prepare('UPDATE levels SET name = ? WHERE name = ?');
            $stmt->execute([$fullName, $shortName]);
        } catch (Throwable $ignored) {
        }
    }

    try {
        db()->exec("UPDATE levels SET period_count = 5 WHERE LOWER(name) LIKE '%inicial%'");
        db()->exec("UPDATE levels SET period_count = 6 WHERE LOWER(name) LIKE '%primaria%'");
        db()->exec("
            UPDATE level_shift_schedules s
            INNER JOIN levels n ON n.id = s.level_id
            SET s.period_count = n.period_count
            WHERE LOWER(n.name) LIKE '%inicial%' OR LOWER(n.name) LIKE '%primaria%'
        ");
    } catch (Throwable $ignored) {
    }
}

function active_levels(): array
{
    ensure_levels_flags();
    return db()->query('SELECT * FROM levels WHERE active = 1 ORDER BY id')->fetchAll();
}

function all_levels(): array
{
    ensure_levels_flags();
    return db()->query('SELECT * FROM levels ORDER BY id')->fetchAll();
}

function school_has_bth(?array $settings = null): bool
{
    $settings ??= school_settings();
    return (int) ($settings['has_bth'] ?? 1) === 1;
}

function normal_shift_enabled(string $shift, ?array $settings = null): bool
{
    $settings ??= school_settings();
    return match ($shift) {
        SHIFT_MORNING => (int) ($settings['normal_morning_enabled'] ?? 1) === 1,
        SHIFT_AFTERNOON => (int) ($settings['normal_afternoon_enabled'] ?? 0) === 1,
        SHIFT_BTH => school_has_bth($settings),
        default => false,
    };
}

function normal_shift_labels(?array $settings = null): array
{
    $settings ??= school_settings();
    $labels = [];
    foreach (shift_labels() as $shift => $label) {
        if (normal_shift_enabled($shift, $settings)) {
            $labels[$shift] = $label;
        }
    }

    return $labels;
}

function bth_label(?array $settings = null): string
{
    $settings ??= school_settings();
    $label = trim((string) ($settings['bth_label'] ?? PROGRAM_BTH));
    if ($label === '' || strcasecmp($label, PROGRAM_BTH) === 0) {
        return BTH_SHIFT_LABEL;
    }

    return $label !== '' ? $label : PROGRAM_BTH;
}

function default_shift_schedule_for_level(array $level, string $shift): array
{
    $levelName = strtolower((string) ($level['name'] ?? ''));
    $isInitial = str_contains($levelName, 'inicial');
    $periodCount = (int) ($level['period_count'] ?? DEFAULT_PERIOD_COUNT);

    if ($shift === SHIFT_MORNING) {
        return [
            'normal_start' => '07:30',
            'winter_start' => '08:00',
            'end_time' => $isInitial ? '11:20' : '12:00',
            'winter_end_time' => $isInitial ? '11:20' : '12:00',
            'period_count' => $periodCount,
        ];
    }

    return [
        'normal_start' => '13:30',
        'winter_start' => '13:30',
        'end_time' => '17:50',
        'winter_end_time' => '17:20',
        'period_count' => $periodCount,
    ];
}

function apply_recommended_schedule_defaults(): void
{
    try {
        db()->exec("
            UPDATE levels
            SET end_time = '12:00:00'
            WHERE LOWER(name) LIKE '%secundaria%' AND end_time = '12:30:00'
        ");

        db()->exec("
            UPDATE level_shift_schedules s
            INNER JOIN levels n ON n.id = s.level_id
            SET s.end_time = '12:00:00', s.winter_end_time = '12:00:00'
            WHERE LOWER(n.name) LIKE '%secundaria%'
              AND s.shift = " . db()->quote(SHIFT_MORNING) . "
              AND s.normal_start = '07:30:00'
              AND s.winter_start = '08:00:00'
              AND s.end_time = '12:30:00'
              AND (s.winter_end_time IS NULL OR s.winter_end_time = '12:30:00')
        ");

        db()->exec("
            UPDATE level_shift_schedules
            SET normal_start = '13:30:00',
                winter_start = '13:30:00',
                end_time = '17:50:00',
                winter_end_time = '17:20:00'
            WHERE shift IN (" . db()->quote(SHIFT_AFTERNOON) . ", " . db()->quote(SHIFT_BTH) . ")
              AND normal_start = '14:00:00'
              AND winter_start = '14:00:00'
              AND end_time = '18:00:00'
              AND (winter_end_time IS NULL OR winter_end_time = '17:30:00')
        ");
    } catch (Throwable $ignored) {
    }
}

function ensure_class_schedules(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS class_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            level_id INT NOT NULL,
            user_id INT NOT NULL,
            weekday TINYINT NOT NULL,
            shift VARCHAR(20) NOT NULL DEFAULT 'manana',
            period_number TINYINT NOT NULL,
            course VARCHAR(80) NOT NULL,
            subject VARCHAR(100) NOT NULL,
            program VARCHAR(30) NOT NULL DEFAULT 'Regular',
            UNIQUE KEY unique_teacher_schedule (user_id, weekday, shift, period_number),
            FOREIGN KEY (level_id) REFERENCES levels(id),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    foreach ([
        "ALTER TABLE class_schedules ADD shift VARCHAR(20) NOT NULL DEFAULT 'manana'",
        "ALTER TABLE class_schedules ADD program VARCHAR(30) NOT NULL DEFAULT 'Regular'",
        "ALTER TABLE class_schedules DROP INDEX unique_teacher_schedule",
        "ALTER TABLE class_schedules ADD UNIQUE KEY unique_teacher_schedule (user_id, weekday, shift, period_number)",
    ] as $sql) {
        try {
            db()->exec($sql);
        } catch (Throwable $ignored) {
        }
    }
}

function ensure_class_makeups(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS class_suspensións (
            id INT AUTO_INCREMENT PRIMARY KEY,
            original_date DATE NOT NULL,
            original_shift VARCHAR(20) NOT NULL,
            reason VARCHAR(255) NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_suspensión (original_date, original_shift)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    db()->exec("
        CREATE TABLE IF NOT EXISTS class_makeups (
            id INT AUTO_INCREMENT PRIMARY KEY,
            suspensión_id INT NULL,
            level_id INT NOT NULL,
            original_date DATE NOT NULL,
            original_shift VARCHAR(20) NOT NULL,
            makeup_date DATE NOT NULL,
            makeup_shift VARCHAR(20) NOT NULL,
            reason VARCHAR(255) NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_level_makeup (level_id, original_date, original_shift, makeup_date, makeup_shift),
            FOREIGN KEY (suspensión_id) REFERENCES class_suspensións(id),
            FOREIGN KEY (level_id) REFERENCES levels(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    try {
        db()->exec('ALTER TABLE class_makeups ADD suspensión_id INT NULL AFTER id');
    } catch (Throwable $ignored) {
    }
}

function ensure_level_shift_schedules(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS level_shift_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            level_id INT NOT NULL,
            shift VARCHAR(20) NOT NULL,
            normal_start TIME NOT NULL,
            winter_start TIME NOT NULL,
            end_time TIME NOT NULL,
            winter_end_time TIME NULL,
            period_count TINYINT NOT NULL DEFAULT 6,
            UNIQUE KEY unique_level_shift (level_id, shift),
            FOREIGN KEY (level_id) REFERENCES levels(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    try {
        db()->exec('ALTER TABLE level_shift_schedules ADD winter_end_time TIME NULL AFTER end_time');
    } catch (Throwable $ignored) {
    }

    $settings = school_settings();
    $levels = all_levels();
    $stmt = db()->prepare(
        'INSERT IGNORE INTO level_shift_schedules
         (level_id, shift, normal_start, winter_start, end_time, winter_end_time, period_count)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    $deleteNonSecondaryBth = db()->prepare('DELETE FROM level_shift_schedules WHERE level_id = ? AND shift = ?');

    foreach ($levels as $level) {
        $morning = default_shift_schedule_for_level($level, SHIFT_MORNING);
        $afternoon = default_shift_schedule_for_level($level, SHIFT_AFTERNOON);
        $stmt->execute([
            (int) $level['id'],
            SHIFT_MORNING,
            $morning['normal_start'],
            $morning['winter_start'],
            $morning['end_time'],
            $morning['winter_end_time'],
            $morning['period_count'],
        ]);
        $stmt->execute([
            (int) $level['id'],
            SHIFT_AFTERNOON,
            $afternoon['normal_start'],
            $afternoon['winter_start'],
            $afternoon['end_time'],
            $afternoon['winter_end_time'],
            $afternoon['period_count'],
        ]);
        if (school_has_bth($settings) && is_secondary_level($level)) {
            $bth = default_shift_schedule_for_level($level, SHIFT_BTH);
            $stmt->execute([
                (int) $level['id'],
                SHIFT_BTH,
                $bth['normal_start'],
                $bth['winter_start'],
                $bth['end_time'],
                $bth['winter_end_time'],
                $bth['period_count'],
            ]);
        } else {
            $deleteNonSecondaryBth->execute([(int) $level['id'], SHIFT_BTH]);
        }
    }

    apply_recommended_schedule_defaults();

    try {
        db()->exec("
            UPDATE level_shift_schedules s
            INNER JOIN levels n ON n.id = s.level_id
            SET s.period_count = n.period_count
            WHERE LOWER(n.name) LIKE '%inicial%' OR LOWER(n.name) LIKE '%primaria%'
        ");
    } catch (Throwable $ignored) {
    }

    db()->exec("
        UPDATE level_shift_schedules
        SET winter_end_time = CASE
            WHEN shift IN (" . db()->quote(SHIFT_AFTERNOON) . ", " . db()->quote(SHIFT_BTH) . ") THEN SUBTIME(end_time, '00:30:00')
            ELSE end_time
        END
        WHERE winter_end_time IS NULL
    ");
}

function ensure_period_time_schedules(): void
{
    ensure_level_shift_schedules();
    db()->exec("
        CREATE TABLE IF NOT EXISTS period_time_schedules (
            id INT AUTO_INCREMENT PRIMARY KEY,
            level_id INT NOT NULL,
            shift VARCHAR(20) NOT NULL,
            period_number TINYINT NOT NULL,
            normal_start TIME NOT NULL,
            normal_end TIME NOT NULL,
            winter_start TIME NOT NULL,
            winter_end TIME NOT NULL,
            UNIQUE KEY unique_period_time (level_id, shift, period_number),
            FOREIGN KEY (level_id) REFERENCES levels(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $levelShifts = db()->query('SELECT * FROM level_shift_schedules ORDER BY level_id, shift')->fetchAll();
    $insert = db()->prepare(
        'INSERT IGNORE INTO period_time_schedules
         (level_id, shift, period_number, normal_start, normal_end, winter_start, winter_end)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($levelShifts as $row) {
        $count = (int) ($row['period_count'] ?? DEFAULT_PERIOD_COUNT);
        if ($count <= 0) {
            continue;
        }

        $normalStart = strtotime($row['normal_start']);
        $normalEnd = strtotime($row['end_time']);
        $winterStart = strtotime($row['winter_start']);
        $winterEnd = strtotime($row['winter_end_time'] ?? $row['end_time']);

        if ($normalStart === false || $normalEnd === false || $winterStart === false || $winterEnd === false) {
            continue;
        }

        $normalMinutes = max(1, (int) floor(($normalEnd - $normalStart) / 60 / $count));
        $winterMinutes = max(1, (int) floor(($winterEnd - $winterStart) / 60 / $count));

        for ($period = 1; $period <= $count; $period++) {
            $periodNormalStart = $normalStart + (($period - 1) * $normalMinutes * 60);
            $periodWinterStart = $winterStart + (($period - 1) * $winterMinutes * 60);
            $periodNormalEnd = $period === $count ? $normalEnd : $periodNormalStart + ($normalMinutes * 60);
            $periodWinterEnd = $period === $count ? $winterEnd : $periodWinterStart + ($winterMinutes * 60);

            $insert->execute([
                (int) $row['level_id'],
                $row['shift'],
                $period,
                date('H:i:s', $periodNormalStart),
                date('H:i:s', $periodNormalEnd),
                date('H:i:s', $periodWinterStart),
                date('H:i:s', $periodWinterEnd),
            ]);
        }
    }
}

function is_secondary_level(?array $level): bool
{
    return $level && str_contains(strtolower((string) $level['name']), 'secundaria');
}

function shift_label(string $shift): string
{
    return shift_labels()[$shift] ?? shift_labels()[DEFAULT_SHIFT];
}

function period_count_for_shift(?array $levelShift, ?array $level, string $shift): int
{
    return (int) ($levelShift['period_count'] ?? $level['period_count'] ?? DEFAULT_PERIOD_COUNT);
}

function ensure_teacher_free_days(): void
{
    db()->exec("
        CREATE TABLE IF NOT EXISTS teacher_free_days (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            weekday TINYINT NOT NULL,
            UNIQUE KEY unique_teacher_free_day (user_id, weekday),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $stmt = db()->query('SELECT id, free_day FROM users WHERE role = ' . db()->quote(ROLE_TEACHER) . ' AND free_day IS NOT NULL');
    $insert = db()->prepare('INSERT IGNORE INTO teacher_free_days (user_id, weekday) VALUES (?, ?)');
    foreach ($stmt->fetchAll() as $row) {
        $insert->execute([(int) $row['id'], (int) $row['free_day']]);
    }
}

function ensure_attendance_period_shift_columns(): void
{
    foreach ([
        "ALTER TABLE attendance_periods ADD shift VARCHAR(20) NOT NULL DEFAULT 'manana'",
        "ALTER TABLE attendance_periods ADD program VARCHAR(30) NOT NULL DEFAULT 'Regular'",
        "ALTER TABLE attendance_periods DROP INDEX unique_user_date_period",
        "ALTER TABLE attendance_periods ADD UNIQUE KEY unique_user_date_period (user_id, attendance_date, shift, period_number)",
    ] as $sql) {
        try {
            db()->exec($sql);
        } catch (Throwable $ignored) {
        }
    }
}

function ensure_attendance_location_columns(): void
{
    foreach ([
        "ALTER TABLE attendance_days ADD shift VARCHAR(20) NOT NULL DEFAULT 'manana'",
        "ALTER TABLE attendance_days DROP INDEX unique_user_date",
        "ALTER TABLE attendance_days ADD UNIQUE KEY unique_user_date (user_id, attendance_date, shift)",
        "ALTER TABLE attendance_days ADD entry_latitude DECIMAL(10, 7) NULL",
        "ALTER TABLE attendance_days ADD entry_longitude DECIMAL(10, 7) NULL",
        "ALTER TABLE attendance_days ADD entry_distance_meters INT NULL",
        "ALTER TABLE attendance_days ADD exit_latitude DECIMAL(10, 7) NULL",
        "ALTER TABLE attendance_days ADD exit_longitude DECIMAL(10, 7) NULL",
        "ALTER TABLE attendance_days ADD exit_distance_meters INT NULL",
    ] as $sql) {
        try {
            db()->exec($sql);
        } catch (Throwable $ignored) {
        }
    }
}

function ensure_user_signature_column(): void
{
    try {
        db()->exec("ALTER TABLE users ADD signature_path VARCHAR(255) NULL");
    } catch (Throwable $ignored) {
    }
}

function ensure_user_work_shift_column(): void
{
    try {
        db()->exec("ALTER TABLE users ADD work_shift VARCHAR(20) NULL");
    } catch (Throwable $ignored) {
    }
}

function save_transparent_signature(string $tmpPath, string $targetPath, string $mime): bool
{
    if (!extension_loaded('gd')) {
        return move_uploaded_file($tmpPath, $targetPath);
    }

    $source = match ($mime) {
        'image/png' => imagecreatefrompng($tmpPath),
        'image/jpeg' => imagecreatefromjpeg($tmpPath),
        'image/webp' => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($tmpPath) : false,
        default => false,
    };

    if (!$source) {
        return false;
    }

    $width = imagesx($source);
    $height = imagesy($source);
    $output = imagecreatetruecolor($width, $height);
    imagealphablending($output, false);
    imagesavealpha($output, true);

    $transparent = imagecolorallocatealpha($output, 255, 255, 255, 127);
    imagefilledrectangle($output, 0, 0, $width, $height, $transparent);

    $minX = $width;
    $minY = $height;
    $maxX = -1;
    $maxY = -1;

    for ($y = 0; $y < $height; $y++) {
        for ($x = 0; $x < $width; $x++) {
            $rgba = imagecolorat($source, $x, $y);
            $colors = imagecolorsforindex($source, $rgba);
            $red = $colors['red'];
            $green = $colors['green'];
            $blue = $colors['blue'];
            $alpha = $colors['alpha'] ?? 0;
            $brightness = ($red + $green + $blue) / 3;
            $range = max($red, $green, $blue) - min($red, $green, $blue);
            $isLightBackground = $brightness > 188 && $range < 36;

            if ($isLightBackground) {
                $pixel = imagecolorallocatealpha($output, 255, 255, 255, 127);
            } else {
                $pixel = imagecolorallocatealpha($output, $red, $green, $blue, $alpha);
                if ($alpha < 120) {
                    $minX = min($minX, $x);
                    $minY = min($minY, $y);
                    $maxX = max($maxX, $x);
                    $maxY = max($maxY, $y);
                }
            }

            imagesetpixel($output, $x, $y, $pixel);
        }
    }

    if ($maxX >= $minX && $maxY >= $minY) {
        $padding = 8;
        $cropX = max(0, $minX - $padding);
        $cropY = max(0, $minY - $padding);
        $cropWidth = min($width - $cropX, ($maxX - $minX + 1) + ($padding * 2));
        $cropHeight = min($height - $cropY, ($maxY - $minY + 1) + ($padding * 2));
        $cropped = imagecreatetruecolor($cropWidth, $cropHeight);
        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        imagefilledrectangle($cropped, 0, 0, $cropWidth, $cropHeight, $transparent);
        imagecopy($cropped, $output, 0, 0, $cropX, $cropY, $cropWidth, $cropHeight);
        imagedestroy($output);
        $output = $cropped;
    }

    $saved = imagepng($output, $targetPath, 0);
    imagedestroy($source);
    imagedestroy($output);

    return $saved;
}

function distance_meters(float $lat1, float $lon1, float $lat2, float $lon2): int
{
    $earthRadius = 6371000;
    $latFrom = deg2rad($lat1);
    $latTo = deg2rad($lat2);
    $latDelta = deg2rad($lat2 - $lat1);
    $lonDelta = deg2rad($lon2 - $lon1);

    $angle = sin($latDelta / 2) ** 2
        + cos($latFrom) * cos($latTo) * sin($lonDelta / 2) ** 2;
    $distance = 2 * atan2(sqrt($angle), sqrt(1 - $angle));

    return (int) round($earthRadius * $distance);
}

