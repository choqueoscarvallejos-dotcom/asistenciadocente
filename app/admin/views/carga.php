<section class="panel admin-section is-active admin-clean-section">
      <?php
        $scheduleBuckets = [];
        foreach ($scheduleRows as $row) {
            $groupKey = implode('|', [
                $row['weekday'],
                $row['shift'],
                $row['user_id'],
                $row['level_id'],
                $row['course'],
                $row['subject'],
                $row['program'],
            ]);

            if (!isset($scheduleBuckets[$groupKey])) {
                $scheduleBuckets[$groupKey] = [
                    'key' => $groupKey,
                    'row' => $row,
                    'rows' => [],
                ];
            }
            $scheduleBuckets[$groupKey]['rows'][] = $row;
        }

        $scheduleGroups = [];
        foreach ($scheduleBuckets as $bucket) {
            usort($bucket['rows'], static fn($a, $b) => (int) $a['period_number'] <=> (int) $b['period_number']);
            $currentGroup = null;

            foreach ($bucket['rows'] as $row) {
                $periodNumber = (int) $row['period_number'];

                if ($currentGroup && $periodNumber === ((int) $currentGroup['period_to'] + 1)) {
                    $currentGroup['period_to'] = $periodNumber;
                    $currentGroup['rows'][] = $row;
                    continue;
                }

                if ($currentGroup) {
                    $scheduleGroups[] = $currentGroup;
                }

                $currentGroup = [
                    'key' => $bucket['key'],
                    'row' => $row,
                    'rows' => [$row],
                    'period_from' => $periodNumber,
                    'period_to' => $periodNumber,
                ];
            }

            if ($currentGroup) {
                $scheduleGroups[] = $currentGroup;
            }
        }

        $scheduleLevels = [];
        foreach ($levels as $levelItem) {
            $levelId = (int) $levelItem['id'];
            $scheduleLevels[$levelId] = [
                'level' => $levelItem,
                'teachers' => $scheduleTeachersByLevel[$levelId] ?? [],
                'teacherGroups' => [],
                'period_count' => 0,
            ];
        }

        foreach ($scheduleGroups as $group) {
            $row = $group['row'];
            $levelId = (int) $row['level_id'];
            $teacherId = (int) $row['user_id'];
            $courseKey = strtolower(trim((string) $row['course']));

            if (!isset($scheduleLevels[$levelId])) {
                $scheduleLevels[$levelId] = [
                    'level' => ['id' => $levelId, 'name' => $row['level_name'], 'period_count' => DEFAULT_PERIOD_COUNT],
                    'teachers' => $scheduleTeachersByLevel[$levelId] ?? [],
                    'teacherGroups' => [],
                    'period_count' => 0,
                ];
            }

            if (!isset($scheduleLevels[$levelId]['teacherGroups'][$teacherId])) {
                $scheduleLevels[$levelId]['teacherGroups'][$teacherId] = [
                    'name' => $row['full_name'],
                    'period_count' => 0,
                    'courses' => [],
                ];
            }

            if (!isset($scheduleLevels[$levelId]['teacherGroups'][$teacherId]['courses'][$courseKey])) {
                $scheduleLevels[$levelId]['teacherGroups'][$teacherId]['courses'][$courseKey] = [
                    'name' => $row['course'],
                    'period_count' => 0,
                    'subjects' => [],
                    'groups' => [],
                ];
            }

            $subjectKey = strtolower(trim((string) $row['subject']));
            $groupPeriodCount = count($group['rows']);
            $scheduleLevels[$levelId]['period_count'] += $groupPeriodCount;
            $scheduleLevels[$levelId]['teacherGroups'][$teacherId]['period_count'] += $groupPeriodCount;
            $scheduleLevels[$levelId]['teacherGroups'][$teacherId]['courses'][$courseKey]['period_count'] += $groupPeriodCount;
            $scheduleLevels[$levelId]['teacherGroups'][$teacherId]['courses'][$courseKey]['subjects'][$subjectKey] = true;
            $scheduleLevels[$levelId]['teacherGroups'][$teacherId]['courses'][$courseKey]['groups'][] = $group;
        }

        $totalTeacherCount = 0;
        foreach ($scheduleLevels as $levelLoad) {
            $totalTeacherCount += count($levelLoad['teacherGroups']);
        }
      ?>
      <div class="section-toolbar">
        <div>
          <h2><?= $isTeacherScheduleEditor ? 'Mi carga horaria' : 'Carga horaria' ?></h2>
          <p class="small-note">Asignación semanal organizada por nivel, docente, curso, materia y periodo.</p>
        </div>
        <span class="list-count"><?= count($scheduleLevels) ?> niveles / <?= $totalTeacherCount ?> docentes / <?= count($scheduleRows) ?> periodos</span>
      </div>

      <?php
        $submittedLevelId = (int) ($_POST['level_id'] ?? $_GET['schedule_level'] ?? 0);
        $firstLevelId = array_key_exists($submittedLevelId, $scheduleLevels)
            ? $submittedLevelId
            : array_key_first($scheduleLevels);
      ?>
      <div class="schedule-level-tabs" data-schedule-level-tabs>
        <?php foreach ($scheduleLevels as $levelId => $levelLoad): ?>
          <button
            class="<?= $levelId === $firstLevelId ? 'is-active' : '' ?>"
            type="button"
            data-schedule-level-tab="<?= (int) $levelId ?>"
          >
            <?= e($levelLoad['level']['name']) ?>
          </button>
        <?php endforeach; ?>
      </div>

      <?php foreach ($scheduleLevels as $levelId => $levelLoad): ?>
        <?php
          $level = $levelLoad['level'];
          $levelTeachers = $levelLoad['teachers'];
          $teacherGroups = $levelLoad['teacherGroups'];
          $firstTeacherId = array_key_first($teacherGroups);
          $teacherListId = 'scheduleTeacherList-' . (int) $levelId;
          $levelMaxPeriod = max(1, min(MAX_PERIOD_COUNT, (int) ($level['period_count'] ?? DEFAULT_PERIOD_COUNT)));
        ?>
        <section class="schedule-level-section <?= $levelId === $firstLevelId ? '' : 'is-hidden' ?>" data-schedule-level-panel="<?= (int) $levelId ?>">
          <div class="section-toolbar tight-toolbar">
            <div>
              <h2><?= e($level['name']) ?></h2>
              <p class="small-note"><?= count($levelTeachers) ?> docentes disponibles · <?= $levelMaxPeriod ?> periodos base.</p>
            </div>
            <span class="list-count"><?= count($teacherGroups) ?> docentes / <?= (int) $levelLoad['period_count'] ?> periodos</span>
          </div>

          <section class="schedule-create-panel" aria-labelledby="schedule-create-title-<?= (int) $levelId ?>">
            <div class="compact-heading">
              <h3 id="schedule-create-title-<?= (int) $levelId ?>">Nueva carga</h3>
              <p class="small-note">Registre un bloque completo de periodos.</p>
            </div>
            <form method="post" action="admin.php" class="form-grid schedule-create-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="save_schedule">
              <input type="hidden" name="section" value="carga">
              <input type="hidden" name="level_id" value="<?= (int) $levelId ?>">
              <?php if ($isTeacherScheduleEditor): ?>
                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
              <?php else: ?>
                <label class="schedule-teacher-field">
                  Docente
                  <select name="user_id" required <?= !$levelTeachers ? 'disabled' : '' ?>>
                    <?php foreach ($levelTeachers as $teacher): ?>
                      <option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
              <?php endif; ?>
              <fieldset class="field-group schedule-days-field">
                <legend>Días</legend>
                <div class="schedule-day-checks">
                  <?php foreach ($weekdays as $number => $name): ?>
                    <label>
                      <input type="checkbox" name="weekdays[]" value="<?= $number ?>" <?= $number === 1 ? 'checked' : '' ?>>
                      <?= e($name) ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </fieldset>
              <label class="schedule-shift-field">
                Turno
                <select name="shift" required>
                  <?php foreach (normal_shift_labels($settings) as $shiftValue => $shiftName): ?>
                    <?php if ($shiftValue !== SHIFT_BTH || ($hasBth && is_secondary_level($level))): ?>
                      <option value="<?= e($shiftValue) ?>"><?= e($shiftName) ?></option>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </select>
              </label>
              <div class="period-range-fields">
                <label>
                  Desde
                  <input type="number" name="period_from" min="1" max="<?= $levelMaxPeriod ?>" value="1" required>
                </label>
                <label>
                  Hasta
                  <input type="number" name="period_to" min="1" max="<?= $levelMaxPeriod ?>" value="1" required>
                </label>
              </div>
              <label class="schedule-course-field">
                Curso
                <input name="course" placeholder="Ej. 3ro A" required>
              </label>
              <label class="schedule-subject-field">
                Materia
                <input name="subject" placeholder="Ej. Matemática" required>
              </label>
              <label class="schedule-program-field">
                Programa
                <select name="program" required>
                  <option value="<?= PROGRAM_REGULAR ?>"><?= PROGRAM_REGULAR ?></option>
                  <?php if ($hasBth && is_secondary_level($level)): ?><option value="<?= PROGRAM_BTH ?>"><?= PROGRAM_BTH ?></option><?php endif; ?>
                </select>
              </label>
              <button class="primary" type="submit" <?= !$levelTeachers ? 'disabled' : '' ?>>Guardar carga</button>
            </form>
          </section>

          <section class="schedule-browser top-space" data-schedule-browser>
            <div class="schedule-browser-column teacher-column">
              <div class="compact-heading">
                <h3>Docentes</h3>
                <p class="small-note">Seleccione un docente.</p>
              </div>
              <div class="schedule-panel-search">
                <label>
                  Buscar docente
                  <input type="search" data-filter-target="#<?= e($teacherListId) ?>" placeholder="Nombre del docente">
                </label>
              </div>
              <div class="schedule-picker-list compact-picker-list" id="<?= e($teacherListId) ?>">
                <?php if (!$teacherGroups): ?>
                  <p class="empty-state">Todavía no hay carga horaria registrada.</p>
                <?php endif; ?>
                <?php foreach ($teacherGroups as $teacherId => $teacherLoad): ?>
                  <button
                    class="schedule-picker-item <?= $teacherId === $firstTeacherId ? 'is-active' : '' ?>"
                    type="button"
                    data-schedule-teacher="<?= (int) $teacherId ?>"
                    data-filter-item
                  >
                    <strong><?= e($teacherLoad['name']) ?></strong>
                    <span><?= count($teacherLoad['courses']) ?> cursos · <?= (int) $teacherLoad['period_count'] ?> periodos</span>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="schedule-browser-column course-column">
              <div class="compact-heading">
                <h3>Cursos</h3>
                <p class="small-note">Seleccione un curso.</p>
              </div>
              <?php foreach ($teacherGroups as $teacherId => $teacherLoad): ?>
                <?php $firstCourseKey = array_key_first($teacherLoad['courses']); ?>
                <div class="schedule-picker-list <?= $teacherId === $firstTeacherId ? '' : 'is-hidden' ?>" data-teacher-courses="<?= (int) $teacherId ?>">
                  <?php foreach ($teacherLoad['courses'] as $courseKey => $courseLoad): ?>
                    <?php $coursePanelId = 'level-' . (int) $levelId . '-teacher-' . (int) $teacherId . '-course-' . substr(md5($courseKey), 0, 10); ?>
                    <button
                      class="schedule-picker-item <?= $courseKey === $firstCourseKey ? 'is-active' : '' ?>"
                      type="button"
                      data-schedule-course="<?= e($coursePanelId) ?>"
                    >
                      <strong><?= e($courseLoad['name']) ?></strong>
                      <span><?= count($courseLoad['subjects']) ?> materias · <?= (int) $courseLoad['period_count'] ?> periodos</span>
                    </button>
                  <?php endforeach; ?>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="schedule-browser-column subject-column">
              <div class="compact-heading">
                <h3>Materias y periodos</h3>
                <p class="small-note">Edite directamente y guarde sin salir de esta pantalla.</p>
              </div>
              <?php foreach ($teacherGroups as $teacherId => $teacherLoad): ?>
                <?php $firstCourseKey = array_key_first($teacherLoad['courses']); ?>
                <?php foreach ($teacherLoad['courses'] as $courseKey => $courseLoad): ?>
                  <?php $coursePanelId = 'level-' . (int) $levelId . '-teacher-' . (int) $teacherId . '-course-' . substr(md5($courseKey), 0, 10); ?>
                  <div
                    class="course-subject-panel <?= ($teacherId === $firstTeacherId && $courseKey === $firstCourseKey) ? '' : 'is-hidden' ?>"
                    data-course-subjects="<?= e($coursePanelId) ?>"
                  >
                    <div class="course-panel-heading">
                      <h4><?= e($courseLoad['name']) ?></h4>
                      <span><?= count($courseLoad['subjects']) ?> materias / <?= (int) $courseLoad['period_count'] ?> periodos</span>
                    </div>
                    <div class="subject-load-list">
                      <?php foreach ($courseLoad['groups'] as $group): ?>
                        <?php
                          $row = $group['row'];
                          $periodLabel = $group['period_from'] === $group['period_to']
                              ? (string) $group['period_from']
                              : $group['period_from'] . '-' . $group['period_to'];
                        ?>
                        <details class="subject-load-card">
                          <summary class="subject-load-header">
                            <div class="schedule-period-badge">
                              <span>Periodos</span>
                              <strong><?= e($periodLabel) ?></strong>
                            </div>
                            <div>
                              <h4><?= e($row['subject']) ?></h4>
                              <p><?= e($weekdays[(int) $row['weekday']] ?? (string) $row['weekday']) ?> · <?= e(shift_label($row['shift'])) ?> · <?= e($row['program']) ?></p>
                            </div>
                            <span class="edit-hint"><span class="edit-open-text">Editar</span><span class="edit-close-text">Cerrar</span></span>
                          </summary>
                          <div class="schedule-edit-grid">
                            <?php foreach ($group['rows'] as $detailRow): ?>
                              <?php
                                $scheduleFormId = 'schedule-form-' . (int) $detailRow['id'];
                                $detailTeachers = $scheduleTeachersByLevel[(int) $detailRow['level_id']] ?? [];
                                $detailMaxPeriod = $levelMaxPeriod;
                              ?>
                              <form id="<?= e($scheduleFormId) ?>" method="post" action="admin.php" class="schedule-period-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="save_schedule">
                                <input type="hidden" name="section" value="carga">
                                <input type="hidden" name="level_id" value="<?= (int) $detailRow['level_id'] ?>">
                                <input type="hidden" name="schedule_id" value="<?= (int) $detailRow['id'] ?>">
                                <div class="schedule-period-title">
                                  <strong>Periodo <?= (int) $detailRow['period_number'] ?></strong>
                                  <span><?= e($detailRow['level_name']) ?></span>
                                </div>
                                <label>
                                  Día
                                  <select name="weekday">
                                    <?php foreach ($weekdays as $number => $name): ?>
                                      <option value="<?= $number ?>" <?= (int) $detailRow['weekday'] === $number ? 'selected' : '' ?>><?= e($name) ?></option>
                                    <?php endforeach; ?>
                                  </select>
                                </label>
                                <label>
                                  Turno
                                  <select name="shift">
                                    <?php foreach (normal_shift_labels($settings) as $shiftValue => $shiftName): ?>
                                      <?php if ($shiftValue !== SHIFT_BTH || ($hasBth && is_secondary_level($level))): ?>
                                        <option value="<?= e($shiftValue) ?>" <?= $detailRow['shift'] === $shiftValue ? 'selected' : '' ?>><?= e($shiftName) ?></option>
                                      <?php endif; ?>
                                    <?php endforeach; ?>
                                  </select>
                                </label>
                                <label>
                                  Periodo
                                  <input type="number" name="period_number" min="1" max="<?= $detailMaxPeriod ?>" value="<?= (int) $detailRow['period_number'] ?>">
                                </label>
                                <?php if ($isTeacherScheduleEditor): ?>
                                  <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                <?php else: ?>
                                  <label>
                                    Docente
                                    <select name="user_id">
                                      <?php foreach ($detailTeachers as $teacher): ?>
                                        <option value="<?= (int) $teacher['id'] ?>" <?= (int) $detailRow['user_id'] === (int) $teacher['id'] ? 'selected' : '' ?>><?= e($teacher['full_name']) ?></option>
                                      <?php endforeach; ?>
                                    </select>
                                  </label>
                                <?php endif; ?>
                                <label>
                                  Curso
                                  <input name="course" value="<?= e($detailRow['course']) ?>">
                                </label>
                                <label>
                                  Materia
                                  <input name="subject" value="<?= e($detailRow['subject']) ?>">
                                </label>
                                <label>
                                  Programa
                                  <select name="program">
                                    <option value="<?= PROGRAM_REGULAR ?>" <?= $detailRow['program'] === PROGRAM_REGULAR ? 'selected' : '' ?>><?= PROGRAM_REGULAR ?></option>
                                    <?php if ($hasBth && is_secondary_level($level)): ?><option value="<?= PROGRAM_BTH ?>" <?= $detailRow['program'] === PROGRAM_BTH ? 'selected' : '' ?>><?= PROGRAM_BTH ?></option><?php endif; ?>
                                  </select>
                                </label>
                                <div class="schedule-period-actions">
                                  <button class="primary" type="submit">Guardar</button>
                                  <button class="danger" type="submit" name="delete_schedule_id" value="<?= (int) $detailRow['id'] ?>" data-confirm="¿Eliminar este periodo de la carga horaria?">Eliminar</button>
                                </div>
                              </form>
                            <?php endforeach; ?>
                          </div>
                        </details>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </div>
          </section>
        </section>
      <?php endforeach; ?>
    </section>
