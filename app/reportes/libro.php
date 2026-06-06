<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/menu.php';

$user = require_login();
if (!can_print($user)) {
    http_response_code(403);
    exit('No tiene permiso para imprimir reportes.');
}
if (empty($_SESSION['report_schema_ready_v3'])) {
    ensure_class_schedules();
    ensure_class_makeups();
    ensure_attendance_period_shift_columns();
    ensure_user_signature_column();
    ensure_user_work_shift_column();
    ensure_level_shift_schedules();
    ensure_school_calendar();
    $_SESSION['report_schema_ready_v3'] = true;
}

$date = $_GET['date'] ?? today();
$levelId = (int) ($_GET['level_id'] ?? 0);
$settings = school_settings();
$schoolDayStatus = school_day_status($date, $settings);
$season = $schoolDayStatus['season'];
$selectedShift = $_GET['shift'] ?? DEFAULT_SHIFT;
if (!empty($schoolDayStatus['special_shift'])) {
    $selectedShift = (string) $schoolDayStatus['special_shift'];
}

$levels = active_levels();
if ($levelId === 0 && $levels) {
    $levelId = (int) $levels[0]['id'];
}
$activeLevelIds = array_map(static fn(array $item): int => (int) $item['id'], $levels);
if ($levelId !== 0 && !in_array($levelId, $activeLevelIds, true) && $levels) {
    $levelId = (int) $levels[0]['id'];
}

$stmt = db()->prepare('SELECT * FROM levels WHERE id = ?');
$stmt->execute([$levelId]);
$level = $stmt->fetch();

$makeupsByOriginalShift = [];
if ($level) {
    $stmt = db()->prepare(
        'SELECT * FROM class_makeups
         WHERE level_id = ? AND original_date = ? AND active = 1
         ORDER BY ' . shift_order_sql('original_shift') . ', makeup_date DESC, id DESC'
    );
    $stmt->execute([$levelId, $date]);
    foreach ($stmt->fetchAll() as $makeupRow) {
        $makeupsByOriginalShift[$makeupRow['original_shift']] ??= $makeupRow;
    }
}
$reportShiftOptions = normal_shift_labels($settings);
foreach ($makeupsByOriginalShift as $makeupShift => $row) {
    $reportShiftOptions[$makeupShift] = shift_label($makeupShift);
}
if (!isset($reportShiftOptions[$selectedShift])) {
    $selectedShift = array_key_first($reportShiftOptions) ?: DEFAULT_SHIFT;
}
if ($selectedShift === SHIFT_BTH && (!school_has_bth($settings) || !is_secondary_level($level))) {
    $selectedShift = array_key_first($reportShiftOptions) ?: DEFAULT_SHIFT;
}

$makeupForPrintedDate = $makeupsByOriginalShift[$selectedShift] ?? null;
$attendanceDate = $makeupForPrintedDate['makeup_date'] ?? $date;
$attendanceShift = $makeupForPrintedDate['makeup_shift'] ?? $selectedShift;
$dataShift = $selectedShift === SHIFT_BTH ? SHIFT_AFTERNOON : $attendanceShift;
$scheduleShift = $selectedShift === SHIFT_BTH ? SHIFT_AFTERNOON : $selectedShift;
$programFilter = $selectedShift === SHIFT_BTH ? PROGRAM_BTH : null;

$stmt = db()->prepare('SELECT * FROM level_shift_schedules WHERE level_id = ? AND shift = ?');
$stmt->execute([$levelId, $selectedShift === SHIFT_BTH ? SHIFT_BTH : $selectedShift]);
$levelShift = $stmt->fetch();

$people = [];
if ($level) {
    $stmt = db()->prepare(
        "SELECT u.*, d.entry_time, d.exit_time, d.status AS day_status, d.notes
         FROM users u
         LEFT JOIN attendance_days d ON d.user_id = u.id AND d.attendance_date = ? AND d.shift = ?
         WHERE u.active = 1
           AND (
             u.role = " . db()->quote(ROLE_DIRECTOR_NUCLEO) . "
             OR (
               u.role IN (" . implode(', ', array_map(fn(string $role): string => db()->quote($role), [ROLE_DIRECTOR, ROLE_SECRETARY, ROLE_PORTER])) . ")
               AND FIND_IN_SET(?, COALESCE(NULLIF(u.work_shift, ''), " . db()->quote(DEFAULT_SHIFT) . ")) > 0
             )
             OR (u.role <> " . db()->quote(ROLE_TEACHER) . " AND u.level_id = ?)
             OR (
               u.role = " . db()->quote(ROLE_TEACHER) . "
               AND u.level_id = ?
               AND (
                 ? = 1
                 OR EXISTS (
                   SELECT 1
                   FROM class_schedules c
                   WHERE c.user_id = u.id
                     AND c.weekday = ?
                     AND c.shift = ?
                     AND (? IS NULL OR c.program = ?)
                 )
                 OR (
                   ? = " . db()->quote(SHIFT_BTH) . "
                   AND FIND_IN_SET(" . db()->quote(SHIFT_BTH) . ", COALESCE(NULLIF(u.work_shift, ''), " . db()->quote(DEFAULT_SHIFT) . ")) > 0
                 )
               )
             )
           )
         ORDER BY " . role_order_sql('u.role') . ", u.full_name"
    );
    $stmt->execute([
        $attendanceDate,
        $dataShift,
        $dataShift,
        $levelId,
        $levelId,
        !empty($schoolDayStatus['special_shift']) ? 1 : 0,
        (int) date('N', strtotime($date)),
        $scheduleShift,
        $programFilter,
        $programFilter,
        $selectedShift,
    ]);
    $people = $stmt->fetchAll();
}

$periodSql = 'SELECT * FROM attendance_periods WHERE user_id = ? AND attendance_date = ? AND shift = ?';
$scheduleSql = 'SELECT * FROM class_schedules WHERE user_id = ? AND weekday = ? AND shift = ?';
if ($programFilter !== null) {
    $periodSql .= ' AND program = ?';
    $scheduleSql .= ' AND program = ?';
}
$periodSql .= ' ORDER BY period_number';
$scheduleSql .= ' ORDER BY period_number';
$periodStmt = db()->prepare($periodSql);
$scheduleStmt = db()->prepare($scheduleSql);

$months = [
    1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL', 5 => 'MAYO', 6 => 'JUNIO',
    7 => 'JULIO', 8 => 'AGOSTO', 9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'
];

function period_name(int $number): string
{
    return ['1er', '2do', '3er', '4to', '5to', '6to', '7mo', '8vo'][$number - 1] ?? $number . 'to';
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php render_pwa_head('Libro imprimible'); ?>
  <link rel="stylesheet" href="styles.css?v=50">
  <link rel="stylesheet" href="asistencia-print.css?v=9">
</head>
<body class="admin-layout">
  <?php render_sidebar($user, 'libro'); ?>

  <div class="admin-content">
    <header class="app-header admin-topbar">
      <div>
        <p class="eyebrow">Reporte diario</p>
        <h1>Libro de asistencia</h1>
      </div>
      <div class="actions">
        <button class="primary" type="button" onclick="window.print()">Imprimir</button>
      </div>
    </header>

    <main>
    <form class="controls" method="get">
      <label>
        Nivel
        <select name="level_id">
          <?php foreach ($levels as $item): ?>
            <option value="<?= (int) $item['id'] ?>" <?= (int) $item['id'] === $levelId ? 'selected' : '' ?>><?= e($item['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        Fecha
        <input type="date" name="date" value="<?= e($date) ?>">
      </label>
      <label>
        Horario aplicado
        <input type="text" value="<?= e($season === 'invierno' ? 'Invierno' : 'Normal') ?>" readonly>
      </label>
      <label>
        Turno
        <select name="shift">
          <?php foreach ($reportShiftOptions as $shiftValue => $shiftName): ?>
            <?php if ($shiftValue !== SHIFT_BTH || is_secondary_level($level)): ?>
              <option value="<?= e($shiftValue) ?>" <?= $selectedShift === $shiftValue ? 'selected' : '' ?>><?= e($shiftValue === SHIFT_BTH ? bth_label($settings) : $shiftName) ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="primary" type="submit">Ver libro</button>
    </form>

    <section class="sheet" id="printArea" style="--sheet-primary: <?= e($settings['color_primary']) ?>; --sheet-secondary: <?= e($settings['color_secondary']) ?>; --sheet-accent: <?= e($settings['color_accent']) ?>;">
      <div class="sheet-top">
        <div class="school-mark">
          <?php if ($settings['logo_path']): ?>
            <img class="sheet-logo" src="<?= e($settings['logo_path']) ?>" alt="Escudo">
          <?php else: ?>
            <div class="logo">UE</div>
          <?php endif; ?>
        </div>
        <div class="title-block">
          <h2>LIBRO DE ASISTENCIA <?= e(date('Y', strtotime($date))) ?></h2>
          <h3><?= e($settings['school_name']) ?></h3>
          <p>NIVEL: <strong><?= e(strtoupper($level['name'] ?? '')) ?></strong></p>
        </div>
        <table class="date-box">
          <tr><th>D&Iacute;A</th><th>MES</th><th>A&Ntilde;O</th><th>TURNO</th></tr>
          <tr>
            <td><?= e(date('d', strtotime($date))) ?></td>
            <td><?= e($months[(int) date('n', strtotime($date))]) ?></td>
            <td><?= e(date('Y', strtotime($date))) ?></td>
            <td><?= e(strtoupper($selectedShift === SHIFT_BTH ? bth_label($settings) : shift_label($selectedShift))) ?></td>
          </tr>
        </table>
      </div>

      <table class="attendance-table">
        <thead>
          <tr>
            <th rowspan="2" class="col-number">N.</th>
            <th rowspan="2" class="col-name">NOMBRES Y APELLIDOS</th>
            <th rowspan="2" class="col-role">CARGO</th>
            <th rowspan="2" class="col-period">PERIODOS</th>
            <th rowspan="2" class="col-course">CURSO</th>
            <th rowspan="2" class="col-subject">MATERIAS</th>
            <th rowspan="2" class="col-content">CONTENIDOS</th>
            <th colspan="2">REGISTRO ENTRADA</th>
            <th colspan="2">REGISTRO SALIDA</th>
            <th rowspan="2" class="col-notes">OBSERVACIONES</th>
          </tr>
          <tr>
            <th class="col-time">HORA</th>
            <th class="col-sign">FIRMA</th>
            <th class="col-time">HORA</th>
            <th class="col-sign">FIRMA</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($people as $index => $person): ?>
            <?php
              $isTeacher = $person['role'] === ROLE_TEACHER;
              $rowCount = $isTeacher ? period_count_for_shift($levelShift ?: null, $level ?: null, $selectedShift) : 1;
              $periodParams = [(int) $person['id'], $attendanceDate, $dataShift];
              if ($programFilter !== null) {
                  $periodParams[] = $programFilter;
              }
              $periodStmt->execute($periodParams);
              $periods = [];
              foreach ($periodStmt->fetchAll() as $period) {
                  $periods[(int) $period['period_number']] = $period;
              }
              $scheduleParams = [(int) $person['id'], (int) date('N', strtotime($date)), $scheduleShift];
              if ($programFilter !== null) {
                  $scheduleParams[] = $programFilter;
              }
              $scheduleStmt->execute($scheduleParams);
              $schedules = [];
              foreach ($scheduleStmt->fetchAll() as $schedule) {
                  $schedules[(int) $schedule['period_number']] = $schedule;
              }
            ?>
            <?php for ($i = 1; $i <= $rowCount; $i++): $period = $periods[$i] ?? []; $assigned = $schedules[$i] ?? []; ?>
              <tr class="<?= $index % 2 === 1 ? 'grouped' : '' ?>">
                <?php if ($i === 1): ?>
                  <td rowspan="<?= $rowCount ?>" class="muted-cell"><?= $index + 1 ?></td>
                  <td rowspan="<?= $rowCount ?>" class="name-cell"><?= e($person['full_name']) ?></td>
                  <td rowspan="<?= $rowCount ?>" class="muted-cell"><?= e(role_label($person['role'])) ?></td>
                <?php endif; ?>
                <td class="muted-cell"><?= $isTeacher ? e(period_name($i)) : '--' ?></td>
                <td><?= e($assigned['course'] ?? $period['course'] ?? '--') ?></td>
                <td><?= e(($assigned['program'] ?? $period['program'] ?? PROGRAM_REGULAR) === PROGRAM_BTH ? PROGRAM_BTH . ' - ' . ($assigned['subject'] ?? $period['subject'] ?? '--') : ($assigned['subject'] ?? $period['subject'] ?? '--')) ?></td>
                <td><?= e($period['content'] ?? '--') ?></td>
                <?php if ($i === 1): ?>
                  <td rowspan="<?= $rowCount ?>" class="muted-cell"><?= e($person['entry_time'] ? substr($person['entry_time'], 0, 5) : ':') ?></td>
                  <td rowspan="<?= $rowCount ?>" class="signature-cell">
                    <?php if ($person['entry_time'] && !empty($person['signature_path'])): ?>
                      <img src="<?= e($person['signature_path']) ?>" alt="Firma">
                    <?php endif; ?>
                  </td>
                  <td rowspan="<?= $rowCount ?>" class="muted-cell"><?= e($person['exit_time'] ? substr($person['exit_time'], 0, 5) : ':') ?></td>
                  <td rowspan="<?= $rowCount ?>" class="signature-cell">
                    <?php if ($person['exit_time'] && !empty($person['signature_path'])): ?>
                      <img src="<?= e($person['signature_path']) ?>" alt="Firma">
                    <?php endif; ?>
                  </td>
                  <td rowspan="<?= $rowCount ?>"><?= e($person['notes'] ?? '') ?></td>
                <?php endif; ?>
              </tr>
            <?php endfor; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
    </main>
  </div>
  <?php render_app_config_script(); ?>
  <script src="admin.js?v=20"></script>
  <script src="pwa.js?v=1"></script>
<?php render_sidebar_script(); ?>
</body>
</html>

