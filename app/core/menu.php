<?php
declare(strict_types=1);

function menu_icon(string $name): string
{
    $icons = [
        'menu' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>',
        'asistencia' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13"/><path d="m3 6 1.5 1.5L7 5"/><path d="m3 12 1.5 1.5L7 11"/><path d="m3 18 1.5 1.5L7 17"/></svg>',
        'contenidos' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5V5a2 2 0 0 1 2-2h12v18H6a2 2 0 0 1-2-1.5Z"/><path d="M8 7h6M8 11h7"/></svg>',
        'firma' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 3l5 5L9 20H4v-5L16 3Z"/><path d="M14 5l5 5"/><path d="M3 21h18"/></svg>',
        'libro' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h11a2 2 0 0 1 2 2v16H7a2 2 0 0 1-2-2V4a1 1 0 0 1 1-1Z"/><path d="M9 7h6M9 11h6M9 15h4"/></svg>',
        'admin' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15.5A3.5 3.5 0 1 0 12 8a3.5 3.5 0 0 0 0 7.5Z"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 0 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6V21a2 2 0 0 1-4 0v-.1a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1A2 2 0 0 1 4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.6-1H3a2 2 0 0 1 0-4h.1a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.3 7A2 2 0 0 1 7 4.2l.1.1a1.7 1.7 0 0 0 1.9.3h.1a1.7 1.7 0 0 0 1-1.6V3a2 2 0 0 1 4 0v.1a1.7 1.7 0 0 0 1 1.6h.1a1.7 1.7 0 0 0 1.9-.3l.1-.1A2 2 0 0 1 19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9v.1a1.7 1.7 0 0 0 1.6 1h.1a2 2 0 0 1 0 4H21a1.7 1.7 0 0 0-1.6 1Z"/></svg>',
        'director' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>',
        'unidad' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18"/><path d="M5 21V8l7-5 7 5v13"/><path d="M9 21v-6h6v6"/></svg>',
        'calendario' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3v4M17 3v4M4 9h16"/><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 13h3M13 13h3M8 17h3"/></svg>',
        'horarios' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
        'personal' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 11a4 4 0 1 0-8 0"/><path d="M3 21a7 7 0 0 1 14 0"/><path d="M17 8a3 3 0 0 1 0 6M19 21a5 5 0 0 0-3-4"/></svg>',
        'carga' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16M4 12h16M4 19h16"/><path d="M8 3v18M16 3v18"/></svg>',
        'reposiciones' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/><path d="M12 7v5l4 2"/></svg>',
        'salir' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/><path d="M14 4h5v16h-5"/></svg>',
    ];

    return $icons[$name] ?? $icons['asistencia'];
}

function render_sidebar(array $user, string $activeMain, string $activeAdmin = '', string $selectedShift = DEFAULT_SHIFT): void
{
    $isAdmin = is_admin_user($user);
    $settings = school_settings();
    $isTeacherScheduleEditor = is_teacher($user) && teacher_schedule_edit_enabled($settings);
    $canManageSchedules = can_manage_schedules($user);
    $toggleClass = $canManageSchedules ? 'sidebar-toggle admin-toggle' : 'sidebar-toggle bottom-toggle';
    $sidebarClass = $canManageSchedules ? 'sidebar sidebar-admin-mobile' : 'sidebar sidebar-bottom-mobile';
    ?>
    <button class="<?= e($toggleClass) ?>" type="button" aria-label="Ocultar o mostrar men&uacute;" aria-expanded="true" title="Ocultar o mostrar men&uacute;"><?= menu_icon('menu') ?></button>
    <aside class="<?= e($sidebarClass) ?>">
      <div class="sidebar-brand">
        <?php if (!empty($settings['logo_path'])): ?>
          <span class="brand-mark brand-logo"><img src="<?= e($settings['logo_path']) ?>" alt="Escudo"></span>
        <?php else: ?>
          <span class="brand-mark">A</span>
        <?php endif; ?>
        <div>
          <strong><?= e($settings['school_name'] ?? 'Asistencia') ?></strong>
          <small><?= e(role_label($user['role'])) ?></small>
        </div>
      </div>
      <nav class="admin-menu" aria-label="Men&uacute; principal">
        <a class="<?= $activeMain === 'asistencia' ? 'active' : '' ?>" href="dashboard.php?section=asistencia"><span><?= menu_icon('asistencia') ?></span> Asistencia</a>
        <?php if (is_teacher($user)): ?>
          <a class="<?= $activeMain === 'contenidos' ? 'active' : '' ?>" href="dashboard.php?section=contenidos&shift=<?= e($selectedShift) ?>"><span><?= menu_icon('contenidos') ?></span> Contenidos</a>
        <?php endif; ?>
        <a class="<?= $activeMain === 'firma' ? 'active' : '' ?>" href="dashboard.php?section=firma"><span><?= menu_icon('firma') ?></span> Mi firma</a>
        <?php if (can_print($user)): ?>
          <a class="<?= $activeMain === 'libro' ? 'active' : '' ?>" href="reporte.php"><span><?= menu_icon('libro') ?></span> Libro imprimible</a>
        <?php endif; ?>
        <?php if ($canManageSchedules && !$isTeacherScheduleEditor): ?>
          <a class="<?= $activeMain === 'admin' ? 'active' : '' ?>" href="admin.php?section=<?= $isAdmin ? 'director' : 'horarios' ?>"><span><?= menu_icon('admin') ?></span> Administraci&oacute;n</a>
          <p class="menu-label">Opciones administrativas</p>
          <?php if ($isAdmin): ?>
            <a class="subitem <?= $activeAdmin === 'director' ? 'active-sub' : '' ?>" href="admin.php?section=director"><span><?= menu_icon('director') ?></span> Director</a>
            <a class="subitem <?= $activeAdmin === 'diseno' ? 'active-sub' : '' ?>" href="admin.php?section=diseno"><span><?= menu_icon('unidad') ?></span> Unidad educativa</a>
          <?php endif; ?>
          <a class="subitem <?= $activeAdmin === 'calendario' ? 'active-sub' : '' ?>" href="admin.php?section=calendario"><span><?= menu_icon('calendario') ?></span> Calendario</a>
          <a class="subitem <?= $activeAdmin === 'horarios' ? 'active-sub' : '' ?>" href="admin.php?section=horarios"><span><?= menu_icon('horarios') ?></span> Horarios</a>
          <?php if ($isAdmin): ?>
            <a class="subitem <?= $activeAdmin === 'personal' ? 'active-sub' : '' ?>" href="admin.php?section=personal"><span><?= menu_icon('personal') ?></span> Personal</a>
          <?php endif; ?>
          <a class="subitem <?= $activeAdmin === 'carga' ? 'active-sub' : '' ?>" href="admin.php?section=carga"><span><?= menu_icon('carga') ?></span> Carga horaria</a>
          <?php if ($isAdmin): ?>
            <a class="subitem <?= $activeAdmin === 'reposiciones' ? 'active-sub' : '' ?>" href="admin.php?section=reposiciones"><span><?= menu_icon('reposiciones') ?></span> Reposiciones</a>
          <?php endif; ?>
        <?php elseif ($isTeacherScheduleEditor): ?>
          <a class="<?= $activeMain === 'admin' ? 'active' : '' ?>" href="admin.php?section=carga"><span><?= menu_icon('carga') ?></span> Carga horaria</a>
        <?php endif; ?>
        <form method="post" action="logout.php" class="logout-form">
          <?= csrf_field() ?>
          <button type="submit"><span><?= menu_icon('salir') ?></span> Salir</button>
        </form>
      </nav>
    </aside>
    <?php
}

function render_sidebar_script(): void
{
    ?>
    <script>
      const sidebarToggle = document.querySelector('.sidebar-toggle');
      const sidebarStorageKey = 'attendanceSidebarHidden';
      const syncSidebarState = () => {
        const hidden = localStorage.getItem(sidebarStorageKey) === '1';
        document.body.classList.toggle('sidebar-hidden', hidden);
        sidebarToggle?.setAttribute('aria-expanded', hidden ? 'false' : 'true');
        sidebarToggle?.setAttribute('title', hidden ? 'Mostrar menu' : 'Ocultar menu');
      };
      syncSidebarState();
      sidebarToggle?.addEventListener('click', () => {
        if (window.matchMedia('(max-width: 900px)').matches) {
          document.body.classList.toggle('sidebar-open');
          sidebarToggle.setAttribute('aria-expanded', document.body.classList.contains('sidebar-open') ? 'true' : 'false');
          return;
        }
        const hidden = !document.body.classList.contains('sidebar-hidden');
        localStorage.setItem(sidebarStorageKey, hidden ? '1' : '0');
        syncSidebarState();
      });
      document.querySelectorAll('.admin-menu a').forEach(link => {
        link.addEventListener('click', () => {
          document.body.classList.remove('sidebar-open');
          document.body.classList.add('page-loading');
          if (window.matchMedia('(max-width: 900px)').matches) {
            sidebarToggle?.setAttribute('aria-expanded', 'false');
          }
        });
      });
    </script>
    <?php
}
