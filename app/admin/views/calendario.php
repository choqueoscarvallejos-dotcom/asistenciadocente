<section class="panel admin-section is-active">
      <h2>Calendario escolar</h2>
      <p class="small-note">
        Registre las fechas de invierno, vacaciones, feriados o d&iacute;as especiales. El sistema aplicar&aacute; el calendario autom&aacute;ticamente.
      </p>
      <div class="calendar-help-grid">
        <article>
          <strong>Horario de invierno</strong>
          <span>Cambia las horas, pero s&iacute; hay clases.</span>
        </article>
        <article>
          <strong>Vacaci&oacute;n de invierno</strong>
          <span>No permite marcar asistencia.</span>
        </article>
        <article>
          <strong>Feriado o suspensi&oacute;n</strong>
          <span>No permite marcar asistencia.</span>
        </article>
        <article>
          <strong>D&iacute;a habilitado especial</strong>
          <span>Permite marcar aunque sea feriado o vacaci&oacute;n.</span>
        </article>
      </div>
      <form method="post" class="form-grid top-space">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_calendar_event">
        <input type="hidden" name="section" value="calendario">
        <label>
          Tipo
          <select name="event_type" required>
            <?php foreach ($calendarTypes as $type => $label): ?>
              <option value="<?= e($type) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Desde
          <input type="date" name="start_date" value="<?= e(today()) ?>" required>
        </label>
        <label>
          Hasta
          <input type="date" name="end_date" value="<?= e(today()) ?>" required>
        </label>
        <label>
          Estado
          <select name="active">
            <option value="1">Activo</option>
            <option value="0">Inactivo</option>
          </select>
        </label>
        <label>
          Turno especial
          <select name="event_shift">
            <?php foreach (shift_labels() as $shiftValue => $shiftName): ?>
              <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                <option value="<?= e($shiftValue) ?>"><?= e($shiftName) ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Observaci&oacute;n
          <input name="note" placeholder="Ej. Vacaci&oacute;n de invierno 2026">
        </label>
        <button class="primary" type="submit">Guardar evento</button>
      </form>

      <table class="data-table top-space">
        <thead>
          <tr>
            <th>Tipo</th>
            <th>Desde</th>
            <th>Hasta</th>
            <th>Turno especial</th>
            <th>Observaci&oacute;n</th>
            <th>Estado</th>
            <th>Acci&oacute;n</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($calendarRows as $row): ?>
            <?php $calendarFormId = 'calendar-form-' . (int) $row['id']; ?>
            <tr>
              <td>
                <select name="event_type" form="<?= e($calendarFormId) ?>">
                  <?php foreach ($calendarTypes as $type => $label): ?>
                    <option value="<?= e($type) ?>" <?= $row['event_type'] === $type ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="date" name="start_date" form="<?= e($calendarFormId) ?>" value="<?= e($row['start_date']) ?>" required></td>
              <td><input type="date" name="end_date" form="<?= e($calendarFormId) ?>" value="<?= e($row['end_date']) ?>" required></td>
              <td>
                <select name="event_shift" form="<?= e($calendarFormId) ?>">
                  <?php foreach (shift_labels() as $shiftValue => $shiftName): ?>
                    <?php if ($shiftValue !== SHIFT_BTH || $hasBth): ?>
                      <option value="<?= e($shiftValue) ?>" <?= ($row['event_shift'] ?? DEFAULT_SHIFT) === $shiftValue ? 'selected' : '' ?>><?= e($shiftName) ?></option>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input name="note" form="<?= e($calendarFormId) ?>" value="<?= e($row['note'] ?? '') ?>"></td>
              <td>
                <select name="active" form="<?= e($calendarFormId) ?>">
                  <option value="1" <?= (int) $row['active'] === 1 ? 'selected' : '' ?>>Activo</option>
                  <option value="0" <?= (int) $row['active'] === 0 ? 'selected' : '' ?>>Inactivo</option>
                </select>
              </td>
              <td>
                <form id="<?= e($calendarFormId) ?>" method="post" class="inline-actions">
                  <?= csrf_field() ?>
                  <input type="hidden" name="section" value="calendario">
                  <input type="hidden" name="calendar_id" value="<?= (int) $row['id'] ?>">
                  <button class="primary" type="submit" name="action" value="save_calendar_event">Guardar</button>
                  <button class="danger" type="submit" name="action" value="delete_calendar_event" data-confirm="¿Eliminar este evento?">Eliminar</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
