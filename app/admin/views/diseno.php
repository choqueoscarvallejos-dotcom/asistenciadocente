<section class="panel admin-section is-active">
      <h2>Datos de la unidad educativa</h2>
      <form method="post" enctype="multipart/form-data" class="school-design-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_brand">
        <input type="hidden" name="section" value="diseno">

        <div class="design-card design-card-main">
          <h3>Identidad</h3>
          <div class="design-grid two-columns">
            <label>
              Nombre de la unidad educativa
              <input name="school_name" value="<?= e($settings['school_name']) ?>" placeholder="Ej. Unidad Educativa Nueva Esperanza" required>
            </label>
            <label>
              Escudo
              <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp">
            </label>
          </div>
        </div>

        <div class="design-card">
          <h3>Colores</h3>
          <div class="design-grid three-columns">
            <label>
              Color principal
              <input type="color" name="color_primary" value="<?= e($settings['color_primary']) ?>">
            </label>
            <label>
              Color secundario
              <input type="color" name="color_secondary" value="<?= e($settings['color_secondary']) ?>">
            </label>
            <label>
              Color de linea
              <input type="color" name="color_accent" value="<?= e($settings['color_accent']) ?>">
            </label>
          </div>
        </div>

        <fieldset class="school-options design-card">
          <legend>Oferta educativa</legend>
          <div class="normal-shift-grid">
            <label class="checkline">
              <input type="checkbox" name="normal_morning_enabled" value="1" <?= normal_shift_enabled(SHIFT_MORNING, $settings) ? 'checked' : '' ?>>
              Turno ma&ntilde;ana normal
            </label>
            <label class="checkline">
              <input type="checkbox" name="normal_afternoon_enabled" value="1" <?= normal_shift_enabled(SHIFT_AFTERNOON, $settings) ? 'checked' : '' ?>>
              Turno tarde normal
            </label>
          </div>
          <div class="school-option-grid">
            <?php foreach ($allLevels as $level): ?>
              <div class="level-edit-row">
                <label class="option-pill">
                  <input type="checkbox" name="active_levels[]" value="<?= (int) $level['id'] ?>" <?= (int) ($level['active'] ?? 1) === 1 ? 'checked' : '' ?>>
                </label>
                <label>
                  Nivel
                  <input name="level_names[<?= (int) $level['id'] ?>]" value="<?= e($level['name']) ?>" required>
                </label>
              </div>
            <?php endforeach; ?>
            <div class="level-edit-row">
              <label class="option-pill option-pill-accent">
                <input type="checkbox" name="has_bth" value="1" <?= $hasBth ? 'checked' : '' ?>>
              </label>
              <label>
                Nivel
                <input name="bth_label" value="<?= e(bth_label($settings)) ?>" required>
              </label>
            </div>
          </div>
        </fieldset>

        <div class="design-card">
          <h3>Ubicaci&oacute;n</h3>
          <div class="design-grid location-grid">
            <label>
              Latitud del colegio
              <input name="latitude" type="number" step="0.0000001" value="<?= e($settings['latitude']) ?>" placeholder="-17.0000000">
            </label>
            <label>
              Longitud del colegio
              <input name="longitude" type="number" step="0.0000001" value="<?= e($settings['longitude']) ?>" placeholder="-65.0000000">
            </label>
            <label>
              Radio permitido metros
              <input name="allowed_radius_meters" type="number" min="<?= SCHOOL_RADIUS_MIN_METERS ?>" max="<?= SCHOOL_RADIUS_MAX_METERS ?>" value="<?= e($settings['allowed_radius_meters']) ?>">
            </label>
            <button type="button" id="captureLocationBtn">Usar mi ubicaci&oacute;n actual</button>
          </div>
        </div>

        <div class="design-actions">
          <button class="primary" type="submit">Guardar dise&ntilde;o</button>
        </div>
      </form>
      <p class="gps-status" id="adminGpsStatus" hidden></p>
      <?php if ($settings['logo_path']): ?>
        <div class="logo-preview">
          <img src="<?= e($settings['logo_path']) ?>" alt="Escudo actual">
          <span>Escudo actual</span>
        </div>
      <?php endif; ?>
    </section>
