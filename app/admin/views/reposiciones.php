<section class="panel admin-section is-active admin-clean-section">
      <div class="section-toolbar">
        <div>
          <h2>Reposiciones</h2>
          <p class="small-note">Registre suspensiones y programe la recuperación por nivel.</p>
        </div>
      </div>

      <div class="split-admin-forms">
      <form method="post" class="form-grid admin-capture-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_suspensión">
        <input type="hidden" name="section" value="reposiciones">
        <label>
          Fecha suspendida
          <input type="date" name="original_date" required>
        </label>
        <label>
          Turno suspendido
          <select name="original_shift" required>
            <?php foreach (shift_labels() as $shiftValue => $shiftName): ?>
              <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                <option value="<?= e($shiftValue) ?>"><?= e($shiftName) ?><?= $shiftValue === SHIFT_BTH ? ' solo Secundaria' : '' ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Motivo
          <input name="reason" placeholder="Ej. suspensión por actividad o emergencia">
        </label>
        <label>
          Estado
          <select name="active">
            <option value="1">Activo</option>
            <option value="0">Inactivo</option>
          </select>
        </label>
        <button class="primary" type="submit">Registrar suspensión</button>
      </form>

      <form method="post" class="form-grid admin-capture-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_makeup">
        <input type="hidden" name="section" value="reposiciones">
        <label>
          Suspensión registrada
          <select name="suspensión_id" required>
            <?php foreach ($suspensiónRows as $row): ?>
              <option value="<?= (int) $row['id'] ?>">
                <?= e($row['original_date']) ?> - <?= e($shifts[$row['original_shift']] ?? $row['original_shift']) ?><?= $row['reason'] ? ' - ' . e($row['reason']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Nivel que repone
          <select name="level_id" required>
            <?php foreach ($levels as $level): ?>
              <option value="<?= (int) $level['id'] ?>"><?= e($level['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Fecha de reposición
          <input type="date" name="makeup_date" required>
        </label>
        <label>
          Turno de reposición
          <select name="makeup_shift" required>
            <?php foreach ([SHIFT_AFTERNOON, SHIFT_MORNING, SHIFT_BTH] as $shiftValue): ?>
              <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                <option value="<?= e($shiftValue) ?>"><?= e(shift_label($shiftValue)) ?><?= $shiftValue === SHIFT_BTH ? ' solo Secundaria' : '' ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Observación
          <input name="reason" placeholder="Opcional">
        </label>
        <label>
          Estado
          <select name="active">
            <option value="1">Activo</option>
            <option value="0">Inactivo</option>
          </select>
        </label>
        <button class="primary" type="submit">Registrar reposicion</button>
      </form>
      </div>

      <div class="list-toolbar top-space">
        <span class="list-count"><?= count($makeupRows) ?> reposiciones</span>
      </div>

      <table class="data-table lean-table top-space">
        <thead>
          <tr>
            <th>Nivel</th>
            <th>Fecha suspendida</th>
            <th>Turno suspendido</th>
            <th>Fecha reposición</th>
            <th>Turno reposición</th>
            <th>Motivo</th>
            <th>Estado</th>
            <th>Accion</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($makeupRows as $row): ?>
            <?php $makeupFormId = 'makeup-form-' . (int) $row['id']; ?>
            <tr>
              <td>
                <select name="level_id" form="<?= e($makeupFormId) ?>">
                  <?php foreach ($levels as $level): ?>
                    <option value="<?= (int) $level['id'] ?>" <?= (int) $row['level_id'] === (int) $level['id'] ? 'selected' : '' ?>><?= e($level['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <?= e($row['original_date']) ?> - <?= e($shifts[$row['original_shift']] ?? $row['original_shift']) ?>
                <input type="hidden" name="suspensión_id" form="<?= e($makeupFormId) ?>" value="<?= (int) $row['suspensión_id'] ?>">
              </td>
              <td><?= e($shifts[$row['original_shift']] ?? $row['original_shift']) ?></td>
              <td><input type="date" name="makeup_date" form="<?= e($makeupFormId) ?>" value="<?= e($row['makeup_date']) ?>" required></td>
              <td>
                <select name="makeup_shift" form="<?= e($makeupFormId) ?>">
                  <?php foreach ([SHIFT_AFTERNOON, SHIFT_MORNING, SHIFT_BTH] as $shiftValue): ?>
                    <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                      <option value="<?= e($shiftValue) ?>" <?= $row['makeup_shift'] === $shiftValue ? 'selected' : '' ?>><?= e(shift_label($shiftValue)) ?></option>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input name="reason" form="<?= e($makeupFormId) ?>" value="<?= e($row['reason'] ?? '') ?>" placeholder="Observación"></td>
              <td>
                <select name="active" form="<?= e($makeupFormId) ?>">
                  <option value="1" <?= (int) $row['active'] === 1 ? 'selected' : '' ?>>Activo</option>
                  <option value="0" <?= (int) $row['active'] === 0 ? 'selected' : '' ?>>Inactivo</option>
                </select>
              </td>
              <td>
                <form id="<?= e($makeupFormId) ?>" method="post" class="inline-actions">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="save_makeup">
                  <input type="hidden" name="section" value="reposiciones">
                  <input type="hidden" name="makeup_id" value="<?= (int) $row['id'] ?>">
                  <button class="primary" type="submit">Guardar</button>
                  <button class="danger" type="submit" name="action" value="delete_makeup" data-confirm="Eliminar esta reposicion?">Eliminar</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
