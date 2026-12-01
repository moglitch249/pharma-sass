<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Super Admin — Pharma SaaS</title>
  <link rel="stylesheet" href="/assets/css/app.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js/dist/chart.umd.js"></script>
  <style>
    /* Slight tint override to distinguish SuperAdmin from Tenant */
    :root {
      --accent: #2563eb;
      --accent-hover: #1d4ed8;
      --sidebar-bg: #1e293b;
      --sidebar-text: #f8fafc;
      --sidebar-hover: #334155;
      --sidebar-active: #475569;
    }
  </style>
</head>
<body class="bg-gray">
  <!-- Toast container -->
  <div id="toast-container" aria-live="polite" aria-atomic="true"></div>
  


  <div id="app">
    <div style="height:100vh;display:flex;align-items:center;justify-content:center">
      <div class="skeleton" style="width:40px;height:40px;border-radius:50%;animation:pulse 1s infinite"></div>
    </div>
  </div>

  <script type="module" src="/assets/js/superadmin/app.js?v=20"></script>
</body>
</html>
