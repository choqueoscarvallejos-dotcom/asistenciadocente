<section class="panel admin-section is-active">
      <h2>Datos del director</h2>
      <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_profile">
        <input type="hidden" name="section" value="director">
        <label>
          Nombre completo
          <input name="full_name" value="<?= e($user['full_name']) ?>" required>
        </label>
        <label>
          Usuario
          <input name="username" value="<?= e($user['username']) ?>" required>
        </label>
        <label>
          Nueva contraseña
          <input name="password" type="password" placeholder="Sin cambio">
        </label>
        <button class="primary" type="submit">Guardar datos</button>
      </form>
      <form method="post" class="teacher-schedule-setting top-space">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="toggle_teacher_schedule_edit">
        <input type="hidden" name="section" value="director">
        <?php $teacherScheduleEnabled = teacher_schedule_edit_enabled($settings); ?>
        <div class="setting-copy">
          <span class="setting-label">Carga horaria para docentes</span>
          <strong><?= $teacherScheduleEnabled ? 'Habilitada' : 'Deshabilitada' ?></strong>
          <p>Permite que cada docente complete y mantenga solo su propia carga horaria.</p>
        </div>
        <label class="switch-control">
          <input type="checkbox" name="teacher_schedule_edit_enabled" value="1" <?= $teacherScheduleEnabled ? 'checked' : '' ?>>
          <span></span>
          <em><?= $teacherScheduleEnabled ? 'Activo' : 'Inactivo' ?></em>
        </label>
        <button class="primary" type="submit">
          Guardar estado
        </button>
      </form>
    </section>
