<section class="panel admin-section is-active admin-clean-section">
      <div class="section-toolbar">
        <div>
          <h2>Horarios</h2>
          <p class="small-note">Configure entrada, salida y periodos por nivel y turno.</p>
        </div>
      </div>
      <div class="admin-levels compact-levels">
        <?php foreach ($levelShiftSchedules as $level): ?>
          <form method="post" class="period-card">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_level">
            <input type="hidden" name="section" value="horarios">
            <input type="hidden" name="level_id" value="<?= (int) $level['level_id'] ?>">
            <input type="hidden" name="shift" value="<?= e($level['shift']) ?>">
            <h3><?= e($level['level_name']) ?> - <?= e(shift_label($level['shift'])) ?></h3>
            <label>
              Entrada normal
              <input type="time" name="normal_start" value="<?= e(substr($level['normal_start'], 0, 5)) ?>" required>
            </label>
            <label>
              Entrada invierno
              <input type="time" name="winter_start" value="<?= e(substr($level['winter_start'], 0, 5)) ?>" required>
            </label>
            <label>
              Salida normal
              <input type="time" name="end_time" value="<?= e(substr($level['end_time'], 0, 5)) ?>" required>
            </label>
            <label>
              Salida invierno
              <input type="time" name="winter_end_time" value="<?= e(substr($level['winter_end_time'] ?? $level['end_time'], 0, 5)) ?>" required>
            </label>
            <label>
              Periodos
              <input type="number" min="1" max="<?= MAX_PERIOD_COUNT ?>" name="period_count" value="<?= (int) $level['period_count'] ?>" required>
            </label>
            <button class="primary" type="submit">Guardar</button>
          </form>
        <?php endforeach; ?>
      </div>

      <div class="section-toolbar top-space tight-toolbar">
        <div>
          <h2>Periodos</h2>
          <p class="small-note">Abra solo el nivel que necesite ajustar.</p>
        </div>
      </div>
      <div class="period-time-list">
        <?php foreach ($levelShiftSchedules as $level): ?>
          <?php
            $periodCount = (int) $level['period_count'];
            $periodTimes = $periodTimesByShift[(int) $level['level_id']][$level['shift']] ?? [];
          ?>
          <details class="period-time-card admin-collapsible">
            <summary><?= e($level['level_name']) ?> - <?= e(shift_label($level['shift'])) ?></summary>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_period_times">
            <input type="hidden" name="section" value="horarios">
            <input type="hidden" name="level_id" value="<?= (int) $level['level_id'] ?>">
            <input type="hidden" name="shift" value="<?= e($level['shift']) ?>">
            <div class="period-time-grid">
              <strong>Periodo</strong>
              <strong>Inicio normal</strong>
              <strong>Fin normal</strong>
              <strong>Inicio invierno</strong>
              <strong>Fin invierno</strong>
              <?php for ($i = 1; $i <= $periodCount; $i++): $time = $periodTimes[$i] ?? []; ?>
                <span><?= e((string) $i) ?></span>
                <input type="time" name="periods[<?= $i ?>][normal_start]" value="<?= e(substr($time['normal_start'] ?? $level['normal_start'], 0, 5)) ?>" required>
                <input type="time" name="periods[<?= $i ?>][normal_end]" value="<?= e(substr($time['normal_end'] ?? $level['end_time'], 0, 5)) ?>" required>
                <input type="time" name="periods[<?= $i ?>][winter_start]" value="<?= e(substr($time['winter_start'] ?? $level['winter_start'], 0, 5)) ?>" required>
                <input type="time" name="periods[<?= $i ?>][winter_end]" value="<?= e(substr($time['winter_end'] ?? ($level['winter_end_time'] ?? $level['end_time']), 0, 5)) ?>" required>
              <?php endfor; ?>
            </div>
            <button class="primary top-space" type="submit">Guardar periodos</button>
          </form>
          </details>
        <?php endforeach; ?>
      </div>
    </section>
