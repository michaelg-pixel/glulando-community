<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>glulando — KI Business Navigator</title>
    <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/app.css?v=20260228-1420">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; background: #F9FAFB; color: #111827; }
        #app-loading { display: flex; align-items: center; justify-content: center; min-height: 100vh; flex-direction: column; gap: 16px; }
        #app-loading .spinner { width: 40px; height: 40px; border: 3px solid #DBEAFE; border-top-color: #1E40AF; border-radius: 50%; animation: spin 0.8s linear infinite; }
        #app-loading p { color: #6B7280; font-size: 14px; }
        @keyframes spin { to { transform: rotate(360deg); } }
        body.dark { background: #0F172A; color: #E2E8F0; }
    </style>
</head>
<body>
    <div id="app">
        <div id="app-loading">
            <div class="spinner"></div>
            <p>glulando wird geladen...</p>
        </div>
    </div>
    <script>
        window.__GLULANDO__ = {
            apiBase: '/api/v1',
            version: '1.2.1',
            env: 'production',
            debug: false,
            features: {},
            tenant: null,
        };
    </script>
    <script src="/assets/js/app.js?v=20260228-1420"></script>
    <script src="/assets/js/pages.js?v=20260228-1420"></script>
</body>
</html>
