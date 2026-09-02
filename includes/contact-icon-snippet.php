<?php
$iconTipe = $tipe ?? "";
?>
<?php if ($iconTipe === "whatsapp"): ?>
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.66 15l-1.1 4 4.1-1.08A10 10 0 1 0 12 2zm5.2 14.3c-.22.62-1.28 1.18-1.78 1.25-.46.07-1.06.1-1.71-.11-.4-.13-.9-.3-1.55-.58-2.73-1.18-4.5-3.95-4.64-4.14-.14-.19-1.11-1.48-1.11-2.82s.7-2 1-2.27c.25-.22.66-.35 1.06-.35.13 0 .25 0 .36.01.12.01.28-.05.44.33.16.39.55 1.34.6 1.44.05.1.08.22.02.35-.06.13-.09.21-.18.33-.09.12-.19.27-.27.36-.09.09-.18.19-.08.37.1.18.44.73.95 1.18 1.03.92 1.9 1.2 2.2 1.34.3.13.48.11.66-.07.18-.18.76-.89.96-1.2.2-.3.4-.25.66-.15.27.1 1.7.8 1.99.95.29.15.48.22.55.34.07.12.07.71-.15 1.33z" fill="currentColor"/></svg>
<?php elseif ($iconTipe === "telepon"): ?>
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15 15 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.24c1.1.37 2.28.57 3.5.57a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.22.2 2.4.57 3.5a1 1 0 0 1-.25 1L6.6 10.8z" fill="currentColor"/></svg>
<?php elseif ($iconTipe === "email"): ?>
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2zm0 2 8 5 8-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
<?php elseif ($iconTipe === "fax"): ?>
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4v3h16v-3h-2M6 14h12v4H6v-4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>
<?php elseif ($iconTipe === "instagram"): ?>
<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3.5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17" cy="7" r="1" fill="currentColor"/></svg>
<?php else: ?>
<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 8v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
<?php endif; ?>
