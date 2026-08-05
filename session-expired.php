<?php
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="pt-BR" data-bs-theme="light" data-theme-preference="auto" data-app-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
    (function () {
        var storageKey = 'piscinar.theme.preference';
        var preference = 'auto';
        var bootstrapThemeMap = {
            light: 'light',
            dark: 'dark',
            wellbeing: 'light',
            'night-city-corpo': 'dark',
            'edgerunner-street': 'dark',
            'futuristic-noir': 'dark',
            walnut: 'light'
        };

        try {
            var storedPreference = window.localStorage ? window.localStorage.getItem(storageKey) : null;
            if (storedPreference === 'auto' || bootstrapThemeMap[storedPreference]) {
                preference = storedPreference;
            }
        } catch (error) {
            preference = 'auto';
        }

        var resolvedAppTheme = preference === 'auto'
            ? ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light')
            : preference;
        var resolvedBootstrapTheme = bootstrapThemeMap[resolvedAppTheme] || 'light';

        document.documentElement.setAttribute('data-theme-preference', preference);
        document.documentElement.setAttribute('data-app-theme', resolvedAppTheme);
        document.documentElement.setAttribute('data-bs-theme', resolvedBootstrapTheme);
        document.documentElement.style.colorScheme = resolvedBootstrapTheme;
    })();
    </script>
    <title>Sessão encerrada</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anton&family=Bebas+Neue&family=Fraunces:opsz,wght@9..144,600;9..144,700&family=IBM+Plex+Mono:wght@400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&family=Lora:wght@500;600;700&family=Michroma&family=Noto+Sans:wght@400;500;600;700&family=Nunito:wght@400;500;600;700&family=Playfair+Display:wght@600;700;800&family=Rajdhani:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;700&family=Syne:wght@700;800&display=swap">
    <script src="<?= htmlspecialchars(app_asset_url('assets/js/theme_preference.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
    <style>
      :root {
        --session-expired-font-body: "Segoe UI", "Inter", system-ui, -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        --session-expired-font-heading: "Segoe UI", "Inter", system-ui, -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        --session-expired-bg:
          radial-gradient(circle at top, rgba(13, 110, 253, 0.12), transparent 34%),
          linear-gradient(180deg, #f5f8ff 0%, #eef3fb 100%);
        --session-expired-overlay: oklch(0% 0 0 / 0.35);
        --session-expired-modal-bg: rgba(255, 255, 255, 0.96);
        --session-expired-modal-border: rgba(13, 110, 253, 0.12);
        --session-expired-modal-shadow: 0 20px 48px rgba(18, 37, 68, 0.18);
        --session-expired-modal-radius: 22px;
        --session-expired-modal-filter: none;
        --session-expired-heading-color: #1f2f4b;
        --session-expired-text-color: #53627b;
        --session-expired-header-bg: linear-gradient(135deg, rgba(13, 110, 253, 0.08), rgba(18, 151, 244, 0.08));
        --session-expired-btn-bg: linear-gradient(135deg, #2e7df6, #1f68d8);
        --session-expired-btn-hover-bg: linear-gradient(135deg, #276fdf, #1a5fc8);
        --session-expired-btn-border: #2e7df6;
        --session-expired-btn-color: oklch(100% 0 0);
        --session-expired-btn-hover-color: oklch(100% 0 0);
        --session-expired-btn-shadow: none;
        --session-expired-btn-hover-shadow: none;
        --session-expired-title-shadow: none;
      }

      body.session-expired-page {
        min-height: 100vh;
        background: var(--session-expired-bg);
        font-family: var(--session-expired-font-body);
      }

      .session-expired-backdrop {
        display: block;
        background: var(--session-expired-overlay);
      }

      .session-expired-backdrop .modal-content {
        background: var(--session-expired-modal-bg);
        border-color: var(--session-expired-modal-border);
        box-shadow: var(--session-expired-modal-shadow);
        border-radius: var(--session-expired-modal-radius);
        color: var(--session-expired-text-color);
        backdrop-filter: var(--session-expired-modal-filter);
        -webkit-backdrop-filter: var(--session-expired-modal-filter);
      }

      .session-expired-backdrop .modal-header {
        background: var(--session-expired-header-bg);
        border-bottom-color: var(--session-expired-modal-border);
        border-top-left-radius: var(--session-expired-modal-radius);
        border-top-right-radius: var(--session-expired-modal-radius);
      }

      .session-expired-backdrop .modal-title {
        color: var(--session-expired-heading-color);
        font-family: var(--session-expired-font-heading);
        text-shadow: var(--session-expired-title-shadow);
      }

      .session-expired-backdrop .modal-body {
        color: var(--session-expired-text-color);
      }

      .session-expired-backdrop .btn-primary {
        background: var(--session-expired-btn-bg);
        border-color: var(--session-expired-btn-border);
        color: var(--session-expired-btn-color);
        box-shadow: var(--session-expired-btn-shadow);
      }

      .session-expired-backdrop .btn-primary:hover,
      .session-expired-backdrop .btn-primary:focus {
        background: var(--session-expired-btn-hover-bg);
        border-color: var(--session-expired-btn-border);
        color: var(--session-expired-btn-hover-color);
        box-shadow: var(--session-expired-btn-hover-shadow);
      }

      [data-bs-theme="dark"] {
        --session-expired-bg:
          radial-gradient(circle at top, rgba(13, 110, 253, 0.18), transparent 36%),
          linear-gradient(180deg, #07111f 0%, #0b1628 100%);
        --session-expired-overlay: rgba(0, 0, 0, 0.58);
        --session-expired-modal-bg: rgba(11, 22, 39, 0.96);
        --session-expired-modal-border: rgba(137, 168, 216, 0.18);
        --session-expired-modal-shadow: 0 22px 48px oklch(0% 0 0 / 0.42);
        --session-expired-heading-color: #eef4ff;
        --session-expired-text-color: #a6b9d7;
        --session-expired-header-bg: linear-gradient(135deg, rgba(84, 166, 255, 0.08), rgba(18, 151, 244, 0.08));
      }

      [data-app-theme="wellbeing"] {
        --session-expired-font-body: "Nunito", "Inter", "Segoe UI", system-ui, -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        --session-expired-font-heading: "Lora", Georgia, "Times New Roman", serif;
        --session-expired-bg:
          radial-gradient(circle at top, oklch(61.80% 0.032 145.18 / 0.12), transparent 34%),
          linear-gradient(180deg, oklch(97.93% 0.003 84.56) 0%, oklch(95.80% 0.008 82.60) 100%);
        --session-expired-overlay: oklch(29% 0 90 / 0.24);
        --session-expired-modal-bg: oklch(98.80% 0.004 84.56 / 0.98);
        --session-expired-modal-border: oklch(89.60% 0.010 80.00);
        --session-expired-modal-shadow: 0 8px 24px oklch(29% 0 90 / 0.12);
        --session-expired-modal-radius: 12px;
        --session-expired-heading-color: oklch(34.85% 0 0);
        --session-expired-text-color: oklch(48.80% 0.006 80.00);
        --session-expired-header-bg: linear-gradient(135deg, oklch(96.70% 0.007 82.60), oklch(91.00% 0.017 76.10));
        --session-expired-btn-bg: linear-gradient(135deg, oklch(61.80% 0.032 145.18), oklch(57.50% 0.034 145.18));
        --session-expired-btn-hover-bg: linear-gradient(135deg, oklch(57.50% 0.034 145.18), oklch(53.80% 0.032 145.18));
        --session-expired-btn-border: oklch(61.80% 0.032 145.18);
        --session-expired-btn-color: oklch(98.80% 0.003 84.56);
      }

      [data-app-theme="night-city-corpo"],
      [data-app-theme="edgerunner-street"],
      [data-app-theme="futuristic-noir"] {
        --session-expired-overlay: oklch(0% 0 0 / 0.52);
      }

      [data-app-theme="night-city-corpo"] {
        --session-expired-font-body: "Rajdhani", "Space Grotesk", "Inter", "Segoe UI", system-ui, sans-serif;
        --session-expired-font-heading: "Rajdhani", "JetBrains Mono", "Courier New", monospace;
        --session-expired-bg: linear-gradient(180deg, oklch(15.21% 0.011 285.06) 0%, oklch(19.51% 0.016 284.82) 100%);
        --session-expired-modal-bg: oklch(23.11% 0.019 284.80 / 0.96);
        --session-expired-modal-border: oklch(84.42% 0.146 209.29 / 0.18);
        --session-expired-modal-shadow: 0 0 0 1px oklch(93.05% 0.197 105.26 / 0.16), 0 18px 42px oklch(0% 0 0 / 0.42);
        --session-expired-modal-radius: 2px;
        --session-expired-heading-color: oklch(93.05% 0.197 105.26);
        --session-expired-text-color: oklch(64.39% 0.031 285.49);
        --session-expired-header-bg: repeating-linear-gradient(135deg, oklch(93.05% 0.197 105.26 / 0.22) 0 8px, oklch(84.42% 0.146 209.29 / 0.10) 8px 16px), linear-gradient(135deg, oklch(23.11% 0.019 284.80) 0%, oklch(20.01% 0.018 284.67) 100%);
        --session-expired-btn-bg: oklch(93.05% 0.197 105.26);
        --session-expired-btn-hover-bg: oklch(84.42% 0.146 209.29);
        --session-expired-btn-border: oklch(93.05% 0.197 105.26);
        --session-expired-btn-color: oklch(15.21% 0.011 285.06);
        --session-expired-btn-hover-color: oklch(15.21% 0.011 285.06);
        --session-expired-btn-shadow: 0 0 0 1px oklch(93.05% 0.197 105.26 / 0.10);
        --session-expired-btn-hover-shadow: 0 0 0 1px oklch(84.42% 0.146 209.29 / 0.20);
      }

      [data-app-theme="edgerunner-street"] {
        --session-expired-font-body: "Noto Sans", "Space Grotesk", "Inter", "Segoe UI", system-ui, sans-serif;
        --session-expired-font-heading: "Bebas Neue", "Anton", "Arial Black", sans-serif;
        --session-expired-bg: linear-gradient(180deg, oklch(13.17% 0.066 312.07) 0%, oklch(18.69% 0.093 313.56) 100%);
        --session-expired-modal-bg: oklch(19.65% 0.098 313.47 / 0.96);
        --session-expired-modal-border: oklch(65.11% 0.249 5.70 / 0.24);
        --session-expired-modal-shadow: 0 16px 0 oklch(65.11% 0.249 5.70 / 0.16), 0 22px 48px oklch(0% 0 0 / 0.38);
        --session-expired-modal-radius: 0 18px 0 18px;
        --session-expired-heading-color: oklch(65.11% 0.249 5.70);
        --session-expired-text-color: oklch(71.39% 0.081 309.71);
        --session-expired-header-bg: linear-gradient(135deg, oklch(65.11% 0.249 5.70) 0%, oklch(24.11% 0.120 312.28) 52%, oklch(84.42% 0.146 209.29) 100%);
        --session-expired-btn-bg: oklch(65.11% 0.249 5.70);
        --session-expired-btn-hover-bg: oklch(84.42% 0.146 209.29);
        --session-expired-btn-border: oklch(65.11% 0.249 5.70);
        --session-expired-btn-color: oklch(13.17% 0.066 312.07);
        --session-expired-btn-hover-color: oklch(13.17% 0.066 312.07);
        --session-expired-btn-shadow: 0 12px 0 oklch(65.11% 0.249 5.70 / 0.12);
        --session-expired-btn-hover-shadow: 0 12px 0 oklch(84.42% 0.146 209.29 / 0.12);
      }

      [data-app-theme="futuristic-noir"] {
        --session-expired-font-body: "IBM Plex Sans", "Space Grotesk", "Inter", "Segoe UI", system-ui, sans-serif;
        --session-expired-font-heading: "Michroma", "Space Grotesk", "Inter", sans-serif;
        --session-expired-bg:
          repeating-linear-gradient(180deg, oklch(81.24% 0.170 76.39 / 0.035) 0 1px, oklch(0% 0 0 / 0) 1px 5px),
          linear-gradient(180deg, oklch(15.71% 0.008 248.36) 0%, oklch(22.07% 0.012 225.75) 100%);
        --session-expired-modal-bg: oklch(23.36% 0.012 225.69 / 0.97);
        --session-expired-modal-border: oklch(81.24% 0.170 76.39 / 0.18);
        --session-expired-modal-shadow: 0 0 0 1px oklch(81.24% 0.170 76.39 / 0.16), 0 18px 42px oklch(0% 0 0 / 0.36);
        --session-expired-modal-radius: 0;
        --session-expired-heading-color: oklch(81.24% 0.170 76.39);
        --session-expired-text-color: oklch(55.35% 0.012 229.03);
        --session-expired-header-bg: linear-gradient(135deg, oklch(27.40% 0.015 226.63) 0%, oklch(23.36% 0.012 225.69) 100%);
        --session-expired-btn-bg: oklch(81.24% 0.170 76.39);
        --session-expired-btn-hover-bg: oklch(66.78% 0.103 194.97);
        --session-expired-btn-border: oklch(81.24% 0.170 76.39);
        --session-expired-btn-color: oklch(15.71% 0.008 248.36);
        --session-expired-btn-hover-color: oklch(15.71% 0.008 248.36);
        --session-expired-btn-shadow: 0 0 0 1px oklch(81.24% 0.170 76.39 / 0.10);
        --session-expired-btn-hover-shadow: 0 0 0 1px oklch(66.78% 0.103 194.97 / 0.20);
      }
      [data-app-theme="walnut"] {
        --session-expired-font-body: "Space Grotesk", "Nunito", "Inter", "Segoe UI", system-ui, -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
        --session-expired-font-heading: "Playfair Display", "Fraunces", "Lora", Georgia, "Times New Roman", serif;
        --session-expired-bg:
          radial-gradient(circle at 14% 18%, oklch(65.32% 0.120 57.87 / 0.16) 0, transparent 24%),
          radial-gradient(circle at 82% 14%, oklch(35.13% 0.033 151.19 / 0.10) 0, transparent 28%),
          linear-gradient(180deg, oklch(94.80% 0.018 70.00) 0%, oklch(91.14% 0.027 69.28) 100%);
        --session-expired-overlay: oklch(20.00% 0.028 60.00 / 0.24);
        --session-expired-modal-bg: oklch(96.40% 0.012 72.00 / 0.96);
        --session-expired-modal-border: oklch(81.20% 0.030 64.00);
        --session-expired-modal-shadow: 0 20px 42px oklch(20.00% 0.028 60.00 / 0.14);
        --session-expired-modal-radius: 18px;
        --session-expired-heading-color: oklch(29.54% 0.039 60.56);
        --session-expired-text-color: oklch(45.80% 0.020 60.80);
        --session-expired-header-bg: linear-gradient(135deg, oklch(96.20% 0.012 72.00), oklch(93.40% 0.020 69.00));
        --session-expired-btn-bg: oklch(65.32% 0.120 57.87);
        --session-expired-btn-hover-bg: oklch(29.54% 0.039 60.56);
        --session-expired-btn-border: oklch(49.50% 0.074 55.00);
        --session-expired-btn-color: oklch(96.20% 0.012 75.00);
        --session-expired-btn-hover-color: oklch(96.20% 0.012 75.00);
        --session-expired-btn-shadow: 0 12px 24px oklch(20.00% 0.028 60.00 / 0.14);
        --session-expired-btn-hover-shadow: 0 16px 30px oklch(20.00% 0.028 60.00 / 0.18);
      }

    </style>
</head>
<body class="session-expired-page d-flex align-items-center justify-content-center">
<div class="modal fade show session-expired-backdrop" tabindex="-1" role="dialog" aria-modal="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Sessão encerrada</h5>
      </div>
      <div class="modal-body">
        <p>Sua sessão expirou por inatividade (3h30). Você será redirecionado para o login.</p>
      </div>
      <div class="modal-footer">
        <a class="btn btn-primary" href="<?= htmlspecialchars(app_url('login.php?reason=session_expired'), ENT_QUOTES, 'UTF-8') ?>">Ir para login agora</a>
      </div>
    </div>
  </div>
</div>
<script>
setTimeout(function(){
  window.location.href = <?= json_encode(app_url('login.php?reason=session_expired')) ?>;
}, 2500);
</script>
</body>
</html>
