<section class="panel admin-section is-active">
      <div class="section-toolbar">
        <div>
          <h2>Gestión de personal</h2>
          <p class="small-note">Administre usuarios, cargos, niveles, estado y días libres.</p>
        </div>
        <button class="primary" type="button" data-dialog-open="person-create-dialog">Nuevo personal</button>
      </div>

      <dialog class="app-dialog" id="person-create-dialog" aria-labelledby="person-create-title">
        <form method="post" class="dialog-card person-register-grid">
          <?= csrf_field() ?>
          <div class="dialog-header">
            <h3 id="person-create-title">Nuevo personal</h3>
            <button class="icon-button" type="button" data-dialog-close aria-label="Cerrar">×</button>
          </div>
          <input type="hidden" name="action" value="create_user">
          <input type="hidden" name="section" value="personal">
          <label>
            Nombre completo
            <input name="full_name" required>
          </label>
          <label>
            Cargo
            <select name="role">
              <?php foreach (app_roles() as $roleValue => $roleName): ?>
                <?php if ($roleValue !== ROLE_ADMIN || $user['role'] === ROLE_ADMIN): ?>
                  <option value="<?= e($roleValue) ?>"><?= e($roleName) ?></option>
                <?php endif; ?>
              <?php endforeach; ?>
            </select>
          </label>
          <label>
            Nivel
            <select name="level_id">
              <option value="">Sin nivel</option>
              <?php foreach ($levels as $level): ?>
                <option value="<?= (int) $level['id'] ?>"><?= e($level['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <fieldset class="field-group">
            <legend>Turno de trabajo</legend>
            <div class="checkbox-grid compact-checks work-shift-checks">
              <?php foreach (shift_labels() as $shiftValue => $shiftName): ?>
                <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                  <label>
                    <input type="checkbox" name="work_shift[]" value="<?= e($shiftValue) ?>" <?= $shiftValue === DEFAULT_SHIFT ? 'checked' : '' ?>>
                    <?= e($shiftName) ?>
                  </label>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <fieldset class="field-group free-days-box">
            <legend>Dias libres (solo docentes)</legend>
            <div class="checkbox-grid compact-checks">
              <?php foreach ($weekdays as $number => $name): ?>
                <label>
                  <input type="checkbox" name="free_days[]" value="<?= $number ?>">
                  <?= e($name) ?>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <label>
            Usuario
            <input name="username" required>
          </label>
          <label>
            Contraseña inicial
            <input name="password" placeholder="Generar automaticamente">
          </label>
          <div class="dialog-actions">
            <button type="button" data-dialog-close>Cancelar</button>
            <button class="primary" type="submit">Registrar</button>
          </div>
        </form>
      </dialog>
    </section>

    <section class="panel admin-section is-active">
      <div class="search-bar">
        <label>
          Buscar personal
          <input type="search" data-filter-target="#teacherCards" placeholder="Nombre, cargo, nivel, usuario o dia libre">
        </label>
      </div>

      <div class="teacher-cards person-edit-list" id="teacherCards">
        <?php foreach ($managedPeople as $person): ?>
          <?php
            $personId = (int) $person['id'];
            $dialogId = 'person-dialog-' . $personId;
            $freeDays = $teacherFreeDays[$personId] ?? [];
            $statusLabel = (int) $person['active'] === 1 ? 'Activo' : 'Inactivo';
          ?>
          <article class="teacher-card person-summary-card" data-filter-item>
            <div class="person-card-header">
              <div>
                <h3><?= e($person['full_name']) ?></h3>
                <p><?= e(role_label($person['role'])) ?><?= $person['level_name'] ? ' - ' . e($person['level_name']) : '' ?></p>
              </div>
              <span class="status-pill <?= (int) $person['active'] === 1 ? 'is-active' : 'is-muted' ?>"><?= e($statusLabel) ?></span>
            </div>
            <dl class="person-meta">
              <div>
                <dt>Usuario</dt>
                <dd><?= e($person['username']) ?></dd>
              </div>
              <div>
                <dt>Dias libres</dt>
                <dd>
                  <?php if ($freeDays): ?>
                    <?= e(implode(', ', array_map(static fn(int $day): string => $weekdays[$day] ?? (string) $day, $freeDays))) ?>
                  <?php else: ?>
                    Sin registro
                  <?php endif; ?>
                </dd>
              </div>
              <?php if (in_array($person['role'], work_shift_roles(), true)): ?>
                <div>
                  <dt>Turno</dt>
                  <dd>
                    <?php
                      $personWorkShifts = array_filter(explode(',', (string) ($person['work_shift'] ?: DEFAULT_SHIFT)));
                      echo e(implode(', ', array_map(static fn(string $shift): string => shift_label($shift), $personWorkShifts)));
                    ?>
                  </dd>
                </div>
              <?php endif; ?>
            </dl>
            <div class="row-actions">
              <button class="primary" type="button" data-dialog-open="<?= e($dialogId) ?>">Editar</button>
            </div>
          </article>

          <dialog class="app-dialog" id="<?= e($dialogId) ?>" aria-labelledby="<?= e($dialogId) ?>-title">
            <form method="post" class="dialog-card teacher-card person-edit-form">
              <?= csrf_field() ?>
              <div class="dialog-header">
                <h3 id="<?= e($dialogId) ?>-title">Editar personal</h3>
                <button class="icon-button" type="button" data-dialog-close aria-label="Cerrar">×</button>
              </div>
              <input type="hidden" name="action" value="update_person">
              <input type="hidden" name="section" value="personal">
              <input type="hidden" name="person_id" value="<?= $personId ?>">
              <label>
                Nombre
                <input name="full_name" value="<?= e($person['full_name']) ?>" required>
              </label>
              <label>
                Cargo
                <select name="role">
                  <?php foreach (app_roles() as $roleValue => $roleName): ?>
                    <?php if ($roleValue !== ROLE_ADMIN || $user['role'] === ROLE_ADMIN || $person['role'] === ROLE_ADMIN): ?>
                      <option value="<?= e($roleValue) ?>" <?= $person['role'] === $roleValue ? 'selected' : '' ?>><?= e($roleName) ?></option>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </select>
              </label>
              <label>
                Nivel
                <select name="level_id">
                  <option value="">Sin nivel</option>
                  <?php foreach ($levels as $level): ?>
                    <option value="<?= (int) $level['id'] ?>" <?= (int) $person['level_id'] === (int) $level['id'] ? 'selected' : '' ?>>
                      <?= e($level['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
              <fieldset class="field-group">
                <legend>Turno de trabajo</legend>
                <?php $personWorkShifts = array_filter(explode(',', (string) ($person['work_shift'] ?: DEFAULT_SHIFT))); ?>
                <div class="checkbox-grid compact-checks work-shift-checks">
                  <?php foreach (shift_labels() as $shiftValue => $shiftName): ?>
                    <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                      <label>
                        <input type="checkbox" name="work_shift[]" value="<?= e($shiftValue) ?>" <?= in_array($shiftValue, $personWorkShifts, true) ? 'checked' : '' ?>>
                        <?= e($shiftName) ?>
                      </label>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
              </fieldset>
              <label>
                Usuario
                <input name="username" value="<?= e($person['username']) ?>" required>
              </label>
              <fieldset class="field-group free-days-box">
                <legend>Dias libres (solo docentes)</legend>
                <div class="checkbox-grid compact-checks">
                  <?php foreach ($weekdays as $number => $name): ?>
                    <label>
                      <input type="checkbox" name="free_days[]" value="<?= $number ?>" <?= in_array($number, $freeDays, true) ? 'checked' : '' ?>>
                      <?= e($name) ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </fieldset>
              <label>
                Estado
                <select name="active">
                  <option value="1" <?= (int) $person['active'] === 1 ? 'selected' : '' ?>>Activo</option>
                  <option value="0" <?= (int) $person['active'] === 0 ? 'selected' : '' ?>>Inactivo</option>
                </select>
              </label>
              <label>
                Nueva contrasena
                <input name="password" type="password" placeholder="Sin cambio">
              </label>
              <div class="dialog-actions">
                <button type="button" data-dialog-close>Cancelar</button>
                <button class="danger" type="submit" name="action" value="delete_person" data-confirm="Eliminar definitivamente este personal y sus registros asociados?">Eliminar</button>
                <button class="primary" type="submit">Guardar</button>
              </div>
            </form>
          </dialog>
        <?php endforeach; ?>
      </div>
    </section>
