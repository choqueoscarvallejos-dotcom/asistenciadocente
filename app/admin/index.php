<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/menu.php';

$user = require_login();
if (!can_manage_schedules($user)) {
    http_response_code(403);
    exit('No tiene permiso para administrar.');
}

$message = '';
$settings = school_settings();
$hasBth = school_has_bth($settings);
$teacherScheduleEditEnabled = teacher_schedule_edit_enabled($settings);
$isTeacherScheduleEditor = is_teacher($user) && $teacherScheduleEditEnabled;
if (empty($_SESSION['admin_schema_ready_v4'])) {
    ensure_class_schedules();
    ensure_class_makeups();
    ensure_attendance_period_shift_columns();
    ensure_level_shift_schedules();
    ensure_period_time_schedules();
    ensure_school_calendar();
    ensure_attendance_audit_logs();
    ensure_user_work_shift_column();
    ensure_teacher_free_days();
    $_SESSION['admin_schema_ready_v4'] = true;
}
$activeSection = $_GET['section'] ?? $_POST['section'] ?? 'director';
if ($activeSection === 'docentes') {
    $activeSection = 'personal';
}
$sectionAliases = [
    'diseño' => 'diseno',
    'reposiciónes' => 'reposiciones',
];
$activeSection = $sectionAliases[$activeSection] ?? $activeSection;
$allowedSections = admin_sections_for_user($user);
if (!in_array($activeSection, $allowedSections, true)) {
    $activeSection = $allowedSections[0] ?? 'horarios';
}

function allowed_managed_role(string $role, array $currentUser): string
{
    if (!array_key_exists($role, app_roles())) {
        return ROLE_TEACHER;
    }

    if ($role === ROLE_ADMIN && ($currentUser['role'] ?? null) !== ROLE_ADMIN) {
        return ROLE_TEACHER;
    }

    return $role;
}

function initial_password(string $submittedPassword): string
{
    $password = trim($submittedPassword);
    if ($password !== '') {
        return $password;
    }

    return bin2hex(random_bytes(4));
}

function work_shift_roles(): array
{
    return [ROLE_DIRECTOR, ROLE_SECRETARY, ROLE_PORTER, ROLE_TEACHER];
}

function normalized_work_shift(string $role, mixed $submittedShift): ?string
{
    if (!in_array($role, work_shift_roles(), true)) {
        return null;
    }

    $submittedShifts = is_array($submittedShift) ? $submittedShift : [$submittedShift];
    $validShifts = [];
    foreach ($submittedShifts as $shift) {
        if (is_string($shift) && array_key_exists($shift, shift_labels())) {
            $validShifts[] = $shift;
        }
    }

    if (!$validShifts) {
        $validShifts = [DEFAULT_SHIFT];
    }

    return implode(',', array_values(array_unique($validShifts)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_post_csrf();
    $action = $_POST['action'] ?? '';
    if (is_admin_user($user)) {
        $allowedActions = null;
    } elseif (($user['role'] ?? null) === ROLE_SECRETARY) {
        $allowedActions = ['save_level', 'save_period_times', 'save_schedule', 'delete_schedule', 'save_calendar_event', 'delete_calendar_event'];
    } elseif ($isTeacherScheduleEditor) {
        $allowedActions = ['save_schedule', 'delete_schedule'];
    } else {
        $allowedActions = [];
    }
    if ($allowedActions !== null && !in_array($action, $allowedActions, true)) {
        http_response_code(403);
        exit('No tiene permiso para esta accion.');
    }

    if ($action === 'toggle_teacher_schedule_edit' && is_admin_user($user)) {
        $enabled = isset($_POST['teacher_schedule_edit_enabled']) ? 1 : 0;
        db()->prepare('UPDATE school_settings SET teacher_schedule_edit_enabled = ? WHERE id = 1')->execute([$enabled]);
        $settings = school_settings();
        $teacherScheduleEditEnabled = teacher_schedule_edit_enabled($settings);
        $message = $enabled
            ? 'Carga horaria habilitada para docentes.'
            : 'Carga horaria deshabilitada para docentes.';
    }

    if ($action === 'update_profile') {
        $password = trim($_POST['password'] ?? '');

        if ($password !== '') {
            $stmt = db()->prepare('UPDATE users SET full_name = ?, username = ?, password_hash = ? WHERE id = ?');
            $stmt->execute([
                trim($_POST['full_name']),
                trim($_POST['username']),
                password_hash($password, PASSWORD_DEFAULT),
                (int) $user['id'],
            ]);
        } else {
            $stmt = db()->prepare('UPDATE users SET full_name = ?, username = ? WHERE id = ?');
            $stmt->execute([
                trim($_POST['full_name']),
                trim($_POST['username']),
                (int) $user['id'],
            ]);
        }

        $message = 'Datos del director actualizados.';
        $user = require_login();
    }

    if ($action === 'save_brand') {
        $logoPath = $settings['logo_path'];

        if (!empty($_FILES['logo']['name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
            $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            $mime = mime_content_type($_FILES['logo']['tmp_name']);

            if (($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $message = 'No se pudo subir el escudo.';
            } elseif ((int) ($_FILES['logo']['size'] ?? 0) > 2 * 1024 * 1024) {
                $message = 'El escudo no debe superar 2 MB.';
            } elseif (isset($allowed[$mime])) {
                $uploadDir = app_root_path('uploads');
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }

                $fileName = 'escudo_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
                $target = $uploadDir . '/' . $fileName;
                move_uploaded_file($_FILES['logo']['tmp_name'], $target);
                $logoPath = 'uploads/' . $fileName;
            } else {
                $message = 'El escudo debe ser una imagen PNG, JPG, GIF o WEBP.';
            }
        }

        $allowedRadius = max(
            SCHOOL_RADIUS_MIN_METERS,
            min(SCHOOL_RADIUS_MAX_METERS, (int) ($_POST['allowed_radius_meters'] ?? SCHOOL_RADIUS_DEFAULT_METERS))
        );

        $stmt = db()->prepare(
            'UPDATE school_settings
             SET school_name = ?, logo_path = ?, color_primary = ?, color_secondary = ?,
             color_accent = ?, active_season = ?, normal_morning_enabled = ?, normal_afternoon_enabled = ?,
             has_bth = ?, bth_label = ?, latitude = ?, longitude = ?, allowed_radius_meters = ?
             WHERE id = 1'
        );
        $stmt->execute([
            trim($_POST['school_name']),
            $logoPath,
            $_POST['color_primary'],
            $_POST['color_secondary'],
            $_POST['color_accent'],
            'normal',
            isset($_POST['normal_morning_enabled']) ? 1 : 0,
            isset($_POST['normal_afternoon_enabled']) ? 1 : 0,
            isset($_POST['has_bth']) ? 1 : 0,
            trim((string) ($_POST['bth_label'] ?? PROGRAM_BTH)) ?: PROGRAM_BTH,
            $_POST['latitude'] !== '' ? $_POST['latitude'] : null,
            $_POST['longitude'] !== '' ? $_POST['longitude'] : null,
            $allowedRadius,
        ]);
        $activeLevelIds = array_map('intval', $_POST['active_levels'] ?? []);
        $levelNames = $_POST['level_names'] ?? [];
        if (is_array($levelNames)) {
            $updateLevelName = db()->prepare('UPDATE levels SET name = ? WHERE id = ?');
            foreach ($levelNames as $levelId => $levelName) {
                $levelName = trim((string) $levelName);
                if ($levelName !== '') {
                    $updateLevelName->execute([$levelName, (int) $levelId]);
                }
            }
        }
        if ($activeLevelIds) {
            db()->exec('UPDATE levels SET active = 0');
            $setLevelActive = db()->prepare('UPDATE levels SET active = 1 WHERE id = ?');
            foreach ($activeLevelIds as $activeLevelId) {
                $setLevelActive->execute([$activeLevelId]);
            }
        }
        $settings = school_settings();
        $hasBth = school_has_bth($settings);
        ensure_level_shift_schedules();
        $message = 'Datos de la unidad educativa guardados.';
    }

    if ($action === 'save_level') {
        $stmt = db()->prepare(
            'UPDATE level_shift_schedules
             SET normal_start = ?, winter_start = ?, end_time = ?, winter_end_time = ?, period_count = ?
             WHERE level_id = ? AND shift = ?'
        );
        $stmt->execute([
            $_POST['normal_start'],
            $_POST['winter_start'],
            $_POST['end_time'],
            $_POST['winter_end_time'],
            max(1, min(MAX_PERIOD_COUNT, (int) $_POST['period_count'])),
            (int) $_POST['level_id'],
            $_POST['shift'],
        ]);
        ensure_period_time_schedules();
        $message = 'Horario por turno actualizado.';
    }

    if ($action === 'save_period_times') {
        $stmt = db()->prepare(
            'INSERT INTO period_time_schedules
             (level_id, shift, period_number, normal_start, normal_end, winter_start, winter_end)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE normal_start = VALUES(normal_start), normal_end = VALUES(normal_end),
             winter_start = VALUES(winter_start), winter_end = VALUES(winter_end)'
        );

        foreach ($_POST['periods'] ?? [] as $number => $period) {
            $stmt->execute([
                (int) $_POST['level_id'],
                $_POST['shift'],
                (int) $number,
                $period['normal_start'],
                $period['normal_end'],
                $period['winter_start'],
                $period['winter_end'],
            ]);
        }

        $message = 'Horarios por periodo actualizados.';
    }

    if ($action === 'save_calendar_event') {
        $startDate = $_POST['start_date'];
        $endDate = $_POST['end_date'];
        $eventShift = $_POST['event_type'] === 'special_workday' ? ($_POST['event_shift'] ?? '') : null;
        if ($eventShift !== null && !array_key_exists($eventShift, shift_labels())) {
            $eventShift = DEFAULT_SHIFT;
        }
        if ($endDate < $startDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        if (!empty($_POST['calendar_id'])) {
            $stmt = db()->prepare(
                'UPDATE school_calendar
                 SET year = ?, event_type = ?, event_shift = ?, start_date = ?, end_date = ?, note = ?, active = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                (int) date('Y', strtotime($startDate)),
                $_POST['event_type'],
                $eventShift,
                $startDate,
                $endDate,
                trim($_POST['note'] ?? ''),
                (int) $_POST['active'],
                (int) $_POST['calendar_id'],
            ]);
            $message = 'Evento de calendario actualizado.';
        } else {
            $stmt = db()->prepare(
                'INSERT INTO school_calendar (year, event_type, event_shift, start_date, end_date, note, active)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                (int) date('Y', strtotime($startDate)),
                $_POST['event_type'],
                $eventShift,
                $startDate,
                $endDate,
                trim($_POST['note'] ?? ''),
                (int) $_POST['active'],
            ]);
            $message = 'Evento de calendario registrado.';
        }
    }

    if ($action === 'delete_calendar_event') {
        db()->prepare('DELETE FROM school_calendar WHERE id = ?')->execute([(int) $_POST['calendar_id']]);
        $message = 'Evento de calendario eliminado.';
    }

    if ($action === 'create_user') {
        $password = initial_password($_POST['password'] ?? '');
        $freeDays = $_POST['free_days'] ?? [];
        $firstFreeDay = $freeDays[0] ?? null;
        $role = allowed_managed_role((string) ($_POST['role'] ?? ROLE_TEACHER), $user);
        $workShift = normalized_work_shift($role, $_POST['work_shift'] ?? DEFAULT_SHIFT);
        $stmt = db()->prepare(
            'INSERT INTO users (full_name, role, level_id, username, password_hash, free_day, work_shift)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim($_POST['full_name']),
            $role,
            $role === ROLE_TEACHER ? ($_POST['level_id'] ?: null) : null,
            trim($_POST['username']),
            password_hash($password, PASSWORD_DEFAULT),
            $firstFreeDay,
            $workShift,
        ]);
        $personId = (int) db()->lastInsertId();
        if ($role === ROLE_TEACHER) {
            $insertFreeDay = db()->prepare('INSERT INTO teacher_free_days (user_id, weekday) VALUES (?, ?)');
            foreach ($freeDays as $freeDay) {
                $insertFreeDay->execute([$personId, (int) $freeDay]);
            }
        }
        $message = 'Personal registrado. Contraseña inicial: ' . $password;
    }

    if ($action === 'update_person') {
        $personId = (int) $_POST['person_id'];
        $password = trim($_POST['password'] ?? '');
        $role = allowed_managed_role((string) ($_POST['role'] ?? ROLE_TEACHER), $user);
        $workShift = normalized_work_shift($role, $_POST['work_shift'] ?? DEFAULT_SHIFT);
        $levelId = $role === ROLE_TEACHER ? ($_POST['level_id'] ?: null) : null;

        if ($password !== '') {
            $stmt = db()->prepare(
                'UPDATE users SET full_name = ?, role = ?, level_id = ?, work_shift = ?, username = ?,
                 active = ?, password_hash = ? WHERE id = ?'
            );
            $stmt->execute([
                trim($_POST['full_name']),
                $role,
                $levelId,
                $workShift,
                trim($_POST['username']),
                (int) $_POST['active'],
                password_hash($password, PASSWORD_DEFAULT),
                $personId,
            ]);
        } else {
            $stmt = db()->prepare(
                'UPDATE users SET full_name = ?, role = ?, level_id = ?, work_shift = ?, username = ?,
                 active = ? WHERE id = ?'
            );
            $stmt->execute([
                trim($_POST['full_name']),
                $role,
                $levelId,
                $workShift,
                trim($_POST['username']),
                (int) $_POST['active'],
                $personId,
            ]);
        }

        $freeDays = $_POST['free_days'] ?? [];
        db()->prepare('DELETE FROM teacher_free_days WHERE user_id = ?')->execute([$personId]);
        if ($role === ROLE_TEACHER) {
            $insertFreeDay = db()->prepare('INSERT INTO teacher_free_days (user_id, weekday) VALUES (?, ?)');
            foreach ($freeDays as $freeDay) {
                $insertFreeDay->execute([$personId, (int) $freeDay]);
            }
        }

        $message = 'Datos del personal actualizados.';
    }

    if ($action === 'delete_person') {
        $personId = (int) $_POST['person_id'];
        if ($personId === (int) $user['id']) {
            $message = 'No puede eliminar su propio usuario.';
        } else {
            try {
                db()->beginTransaction();

                db()->prepare('DELETE FROM teacher_free_days WHERE user_id = ?')->execute([$personId]);
                db()->prepare('DELETE FROM class_schedules WHERE user_id = ?')->execute([$personId]);
                db()->prepare('UPDATE users SET active = 0 WHERE id = ?')->execute([$personId]);

                db()->commit();

                $message = 'Personal desactivado. Sus registros anteriores se conservaron.';
            } catch (Throwable $exception) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                $message = 'No se pudo desactivar el personal: ' . $exception->getMessage();
            }
        }
    }

    if (isset($_POST['delete_schedule_id'])) {
        if ($isTeacherScheduleEditor) {
            $stmt = db()->prepare('DELETE FROM class_schedules WHERE id = ? AND user_id = ?');
            $stmt->execute([(int) $_POST['delete_schedule_id'], (int) $user['id']]);
            $message = $stmt->rowCount() > 0 ? 'Carga horaria eliminada.' : 'No puede eliminar carga horaria de otro docente.';
        } else {
            db()->prepare('DELETE FROM class_schedules WHERE id = ?')->execute([(int) $_POST['delete_schedule_id']]);
            $message = 'Carga horaria eliminada.';
        }
    } elseif ($action === 'save_schedule') {
        if ($isTeacherScheduleEditor) {
            $_POST['user_id'] = (int) $user['id'];
            $_POST['level_id'] = (int) ($user['level_id'] ?? 0);
        }
        if (!$hasBth && ($_POST['shift'] === SHIFT_BTH || $_POST['program'] === PROGRAM_BTH)) {
            $message = 'Este colegio no tiene BTH habilitado.';
        } elseif (!normal_shift_enabled((string) ($_POST['shift'] ?? ''), $settings)) {
            $message = 'Ese turno no esta habilitado como turno normal de clases.';
        } else {
            $levelId = (int) ($_POST['level_id'] ?? 0);
            $levelStmt = db()->prepare('SELECT * FROM levels WHERE id = ? AND active = 1');
            $levelStmt->execute([$levelId]);
            $scheduleLevel = $levelStmt->fetch();
            $teacherStmt = db()->prepare('SELECT id FROM users WHERE id = ? AND role = ? AND level_id = ? AND active = 1');
            $teacherStmt->execute([(int) ($_POST['user_id'] ?? 0), ROLE_TEACHER, $levelId]);
            $teacherBelongsToLevel = (bool) $teacherStmt->fetch();

            if ($isTeacherScheduleEditor && !empty($_POST['schedule_id'])) {
                $ownerStmt = db()->prepare('SELECT COUNT(*) FROM class_schedules WHERE id = ? AND user_id = ?');
                $ownerStmt->execute([(int) $_POST['schedule_id'], (int) $user['id']]);
                if ((int) $ownerStmt->fetchColumn() === 0) {
                    $message = 'No puede editar carga horaria de otro docente.';
                    goto end_schedule_save;
                }
            }

            if (!$scheduleLevel) {
                $message = 'Seleccione un nivel valido para la carga horaria.';
            } elseif (!$teacherBelongsToLevel) {
                $message = 'El docente seleccionado no pertenece a ese nivel.';
            } elseif ($_POST['shift'] === SHIFT_BTH && !is_secondary_level($scheduleLevel)) {
                $message = 'BTH solo se puede registrar para Secundaria.';
            } else {
            $maxSchedulePeriod = max(1, min(MAX_PERIOD_COUNT, (int) ($scheduleLevel['period_count'] ?? DEFAULT_PERIOD_COUNT)));
            $periodFrom = isset($_POST['period_from']) && $_POST['period_from'] !== '' ? (int) $_POST['period_from'] : (int) ($_POST['period_number'] ?? 1);
            $periodTo = isset($_POST['period_to']) && $_POST['period_to'] !== '' ? (int) $_POST['period_to'] : $periodFrom;
            if ($_POST['shift'] === SHIFT_BTH) {
                $periodFrom = max(1, min($maxSchedulePeriod, $periodFrom));
                $periodTo = max(1, min($maxSchedulePeriod, $periodTo));
                $_POST['program'] = PROGRAM_BTH;
            } else {
                $periodFrom = max(1, min($maxSchedulePeriod, $periodFrom));
                $periodTo = max(1, min($maxSchedulePeriod, $periodTo));
            }
            if ($periodFrom > $periodTo) {
                [$periodFrom, $periodTo] = [$periodTo, $periodFrom];
            }

        if (!empty($_POST['schedule_id'])) {
            $stmt = db()->prepare(
                'UPDATE class_schedules
                 SET level_id = ?, user_id = ?, weekday = ?, shift = ?, period_number = ?,
                 course = ?, subject = ?, program = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                (int) $_POST['level_id'],
                (int) $_POST['user_id'],
                (int) $_POST['weekday'],
                $_POST['shift'],
                $periodFrom,
                trim($_POST['course']),
                trim($_POST['subject']),
                $_POST['program'],
                (int) $_POST['schedule_id'],
            ]);
        } else {
            $selectedWeekdays = array_values(array_unique(array_filter(
                array_map('intval', (array) ($_POST['weekdays'] ?? [$_POST['weekday'] ?? 1])),
                static fn(int $day): bool => $day >= 1 && $day <= 5
            )));
            if (!$selectedWeekdays) {
                $selectedWeekdays = [1];
            }

            $stmt = db()->prepare(
                'INSERT INTO class_schedules (level_id, user_id, weekday, shift, period_number, course, subject, program)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE level_id = VALUES(level_id), course = VALUES(course),
                 subject = VALUES(subject), program = VALUES(program)'
            );
            foreach ($selectedWeekdays as $weekday) {
                for ($periodNumber = $periodFrom; $periodNumber <= $periodTo; $periodNumber++) {
                    $stmt->execute([
                        (int) $_POST['level_id'],
                        (int) $_POST['user_id'],
                        $weekday,
                        $_POST['shift'],
                        $periodNumber,
                        trim($_POST['course']),
                        trim($_POST['subject']),
                        $_POST['program'],
                    ]);
                }
            }
        }
        $dayCount = isset($selectedWeekdays) ? count($selectedWeekdays) : 1;
        $message = $periodFrom === $periodTo
            ? 'Carga horaria guardada' . ($dayCount > 1 ? ' en ' . $dayCount . ' días.' : '.')
            : 'Carga horaria guardada del periodo ' . $periodFrom . ' al ' . $periodTo . ($dayCount > 1 ? ' en ' . $dayCount . ' días.' : '.');
            }
        }
    }
    end_schedule_save:

    if ($action === 'delete_schedule') {
        if ($isTeacherScheduleEditor) {
            $stmt = db()->prepare('DELETE FROM class_schedules WHERE id = ? AND user_id = ?');
            $stmt->execute([(int) $_POST['schedule_id'], (int) $user['id']]);
            $message = $stmt->rowCount() > 0 ? 'Carga horaria eliminada.' : 'No puede eliminar carga horaria de otro docente.';
        } else {
            db()->prepare('DELETE FROM class_schedules WHERE id = ?')->execute([(int) $_POST['schedule_id']]);
            $message = 'Carga horaria eliminada.';
        }
    }

    if ($action === 'delete_suspensión') {
        db()->prepare('DELETE FROM class_makeups WHERE suspensión_id = ?')->execute([(int) $_POST['suspensión_id']]);
        db()->prepare('DELETE FROM class_suspensións WHERE id = ?')->execute([(int) $_POST['suspensión_id']]);
        $message = 'Suspensión eliminada.';
    }

    if ($action === 'delete_makeup') {
        db()->prepare('DELETE FROM class_makeups WHERE id = ?')->execute([(int) $_POST['makeup_id']]);
        $message = 'Reposición eliminada.';
    }

    if ($action === 'save_suspensión') {
        if (!$hasBth && $_POST['original_shift'] === SHIFT_BTH) {
            $message = 'Este colegio no tiene BTH habilitado.';
        } else {
        if (!empty($_POST['suspensión_id'])) {
            $stmt = db()->prepare(
                'UPDATE class_suspensións
                 SET original_date = ?, original_shift = ?, reason = ?, active = ?
                 WHERE id = ?'
            );
            $stmt->execute([
                $_POST['original_date'],
                $_POST['original_shift'],
                trim($_POST['reason'] ?? ''),
                (int) $_POST['active'],
                (int) $_POST['suspensión_id'],
            ]);
            $message = 'Suspensión actualizada.';
        } else {
        $stmt = db()->prepare(
            'INSERT INTO class_suspensións (original_date, original_shift, reason, active)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE reason = VALUES(reason), active = VALUES(active)'
        );
        $stmt->execute([
            $_POST['original_date'],
            $_POST['original_shift'],
            trim($_POST['reason'] ?? ''),
            (int) $_POST['active'],
        ]);
        $message = 'Suspensión registrada para todos los niveles.';
        }
    }

        }
    if ($action === 'save_makeup') {
        $suspensiónStmt = db()->prepare('SELECT * FROM class_suspensións WHERE id = ?');
        $suspensiónStmt->execute([(int) $_POST['suspensión_id']]);
        $suspensión = $suspensiónStmt->fetch();

        $stmt = db()->prepare('SELECT * FROM levels WHERE id = ?');
        $stmt->execute([(int) $_POST['level_id']]);
        $makeupLevel = $stmt->fetch();

        if (!$suspensión) {
            $message = 'Primero debe seleccionar una suspensión registrada.';
        } elseif (!$hasBth && ($suspensión['original_shift'] === SHIFT_BTH || $_POST['makeup_shift'] === SHIFT_BTH)) {
            $message = 'Este colegio no tiene BTH habilitado.';
        } elseif (!is_secondary_level($makeupLevel) && ($suspensión['original_shift'] === SHIFT_BTH || $_POST['makeup_shift'] === SHIFT_BTH)) {
            $message = 'BTH solo se puede registrar para Secundaria.';
        } else {
            if (is_secondary_level($makeupLevel)) {
                $conflictStmt = db()->prepare(
                    'SELECT COUNT(*) FROM class_makeups
                     WHERE level_id = ? AND makeup_date = ? AND active = 1
                     AND id <> ?
                     AND ((? = ' . db()->quote(SHIFT_BTH) . ' AND makeup_shift <> ' . db()->quote(SHIFT_BTH) . ')
                       OR (? <> ' . db()->quote(SHIFT_BTH) . ' AND makeup_shift = ' . db()->quote(SHIFT_BTH) . '))'
                );
                $conflictStmt->execute([
                    (int) $_POST['level_id'],
                    $_POST['makeup_date'],
                    (int) ($_POST['makeup_id'] ?? 0),
                    $_POST['makeup_shift'],
                    $_POST['makeup_shift'],
                ]);
                if ((int) $conflictStmt->fetchColumn() > 0) {
                    $message = 'BTH debe reponerse en otro día para no chocar con la reposición regular.';
                    goto end_makeup_save;
                }
            }

            if (!empty($_POST['makeup_id'])) {
                $stmt = db()->prepare(
                    'UPDATE class_makeups
                     SET suspensión_id = ?, level_id = ?, original_date = ?, original_shift = ?,
                     makeup_date = ?, makeup_shift = ?, reason = ?, active = ?
                     WHERE id = ?'
                );
                $stmt->execute([
                    (int) $suspensión['id'],
                    (int) $_POST['level_id'],
                    $suspensión['original_date'],
                    $suspensión['original_shift'],
                    $_POST['makeup_date'],
                    $_POST['makeup_shift'],
                    trim($_POST['reason'] ?? '') ?: $suspensión['reason'],
                    (int) $_POST['active'],
                    (int) $_POST['makeup_id'],
                ]);
                $message = 'Reposición actualizada.';
            } else {
            $stmt = db()->prepare(
                'INSERT INTO class_makeups
                 (suspensión_id, level_id, original_date, original_shift, makeup_date, makeup_shift, reason, active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE reason = VALUES(reason), active = VALUES(active)'
            );
            $stmt->execute([
                (int) $suspensión['id'],
                (int) $_POST['level_id'],
                $suspensión['original_date'],
                $suspensión['original_shift'],
                $_POST['makeup_date'],
                $_POST['makeup_shift'],
                trim($_POST['reason'] ?? '') ?: $suspensión['reason'],
                (int) $_POST['active'],
            ]);
            $message = 'Reposición de clases registrada.';
            }
        }
        end_makeup_save:
    }
}

$settings = school_settings();
$teacherScheduleEditEnabled = teacher_schedule_edit_enabled($settings);
$isTeacherScheduleEditor = is_teacher($user) && $teacherScheduleEditEnabled;
$allLevels = [];
$levels = [];
$hasBth = school_has_bth($settings);
$calendarTypes = [];
$calendarRows = [];
$levelShiftSchedules = [];
$periodTimesByShift = [];
$managedPeople = [];
$teacherFreeDays = [];
$scheduleTeachersByLevel = [];
$scheduleRows = [];
$suspensiónRows = [];
$makeupRows = [];
$weekdays = weekday_labels();
$shifts = shift_labels();
if ($activeSection === 'diseno') {
    $allLevels = all_levels();
}

if ($activeSection === 'calendario') {
    $calendarTypes = calendar_event_types();
    $calendarRows = db()->query(
        'SELECT * FROM school_calendar ORDER BY start_date DESC, id DESC LIMIT 80'
    )->fetchAll();
}

if ($activeSection === 'horarios') {
    ensure_levels_flags();
    $levelShiftSchedules = db()->query(
        'SELECT s.*, n.name AS level_name
         FROM level_shift_schedules s
         INNER JOIN levels n ON n.id = s.level_id
         WHERE n.active = 1 AND (s.shift <> ' . db()->quote(SHIFT_BTH) . ' OR (' . ($hasBth ? '1' : '0') . ' = 1 AND LOWER(n.name) LIKE "%secundaria%"))
         ORDER BY n.id, ' . shift_order_sql('s.shift')
    )->fetchAll();
    $periodTimeRows = db()->query(
        'SELECT * FROM period_time_schedules ORDER BY level_id, ' . shift_order_sql('shift') . ', period_number'
    )->fetchAll();
    foreach ($periodTimeRows as $row) {
        $periodTimesByShift[(int) $row['level_id']][$row['shift']][(int) $row['period_number']] = $row;
    }
}

if (in_array($activeSection, ['personal', 'carga', 'reposiciones'], true)) {
    $levels = active_levels();
    if ($activeSection === 'carga' && $isTeacherScheduleEditor) {
        $teacherLevelId = (int) ($user['level_id'] ?? 0);
        $levels = array_values(array_filter(
            $levels,
            static fn(array $levelItem): bool => (int) $levelItem['id'] === $teacherLevelId
        ));
    }
}

if ($activeSection === 'personal') {
    $managedPeople = db()->query(
        'SELECT u.*, n.name AS level_name
         FROM users u
         LEFT JOIN levels n ON n.id = u.level_id
         ORDER BY ' . role_order_sql('u.role') . ', n.name, u.full_name'
    )->fetchAll();
    foreach (db()->query('SELECT user_id, weekday FROM teacher_free_days') as $row) {
        $teacherFreeDays[(int) $row['user_id']][] = (int) $row['weekday'];
    }
}

if ($activeSection === 'carga') {
    if ($isTeacherScheduleEditor) {
        $stmt = db()->prepare('SELECT id, full_name, level_id FROM users WHERE id = ? AND role = ? AND active = 1');
        $stmt->execute([(int) $user['id'], ROLE_TEACHER]);
    } else {
        $stmt = db()->prepare('SELECT id, full_name, level_id FROM users WHERE role = ' . db()->quote(ROLE_TEACHER) . ' AND active = 1 ORDER BY full_name');
        $stmt->execute();
    }
    foreach ($stmt->fetchAll() as $teacher) {
        $scheduleTeachersByLevel[(int) $teacher['level_id']][] = $teacher;
    }
    $scheduleSql = "SELECT c.*, u.full_name, n.name AS level_name
         FROM class_schedules c
         INNER JOIN users u ON u.id = c.user_id
         INNER JOIN levels n ON n.id = c.level_id
         WHERE n.active = 1 AND (c.shift <> " . db()->quote(SHIFT_BTH) . " OR " . ($hasBth ? '1' : '0') . " = 1)";
    if ($isTeacherScheduleEditor) {
        $scheduleSql .= ' AND c.user_id = ' . (int) $user['id'];
    }
    $scheduleSql .= " ORDER BY c.weekday, " . shift_order_sql('c.shift') . ", c.period_number, u.full_name";
    $scheduleRows = db()->query($scheduleSql)->fetchAll();
}

if ($activeSection === 'reposiciones') {
    $suspensiónRows = db()->query(
        "SELECT *
         FROM class_suspensións
         ORDER BY original_date DESC, " . shift_order_sql('original_shift')
    )->fetchAll();
    $makeupRows = db()->query(
        "SELECT m.*, n.name AS level_name
         FROM class_makeups m
         INNER JOIN levels n ON n.id = m.level_id
         ORDER BY m.makeup_date DESC, " . shift_order_sql('m.makeup_shift') . ", n.name"
    )->fetchAll();
}

$isAjaxRequest = ($_SERVER['HTTP_X_ADMIN_PARTIAL'] ?? '') === '1';
function admin_view_path(string $section): string
{
    return __DIR__ . '/views/' . $section . '.php';
}

if ($isAjaxRequest) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<main>';
    if ($message) {
        echo '<p class="success">' . e($message) . '</p>';
    }
    $adminView = admin_view_path($activeSection);
    if (is_file($adminView)) {
        require $adminView;
    } else {
        echo '<p class="alert">No se encontro la pantalla solicitada: ' . e($activeSection) . '.</p>';
    }
    echo '</main>';
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php render_pwa_head('Administración'); ?>
  <link rel="stylesheet" href="styles.css?v=50">
</head>
<body class="admin-layout">
  <?php render_sidebar($user, 'admin', $activeSection); ?>

  <div class="admin-content">
    <header class="app-header admin-topbar">
      <div>
        <p class="eyebrow">Dirección</p>
        <h1>Administración del sistema</h1>
      </div>
    </header>

    <main>
    <?php if ($message): ?><p class="success"><?= e($message) ?></p><?php endif; ?>

    <?php
    $adminView = admin_view_path($activeSection);
    if (is_file($adminView)) {
        require $adminView;
    } else {
        echo '<p class="alert">No se encontro la pantalla solicitada: ' . e($activeSection) . '.</p>';
    }
    ?>    </main>
  </div>
  <?php render_app_config_script(); ?>
  <script src="admin.js?v=20"></script>
  <script src="pwa.js?v=1"></script>
<?php render_sidebar_script(); ?>
</body>
</html>



