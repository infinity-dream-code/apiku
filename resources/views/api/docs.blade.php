<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SELAMET API Docs</title>
    <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui.css">
    <style>
        body { margin: 0; background: #fafafa; }
        .topbar { display: none; }
        .selamet-banner {
            background: #0f172a;
            color: #f8fafc;
            padding: 14px 24px;
            font-family: ui-sans-serif, system-ui, sans-serif;
        }
        .selamet-banner h1 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: 0.02em;
        }
        .selamet-banner p {
            margin: 4px 0 0;
            opacity: 0.75;
            font-size: 0.875rem;
        }
        .selamet-banner a { color: #93c5fd; }
    </style>
</head>
<body>
    <div class="selamet-banner">
        <h1>SELAMET API Documentation</h1>
        <p>
            OpenAPI / Swagger UI ·
            Spec: <a href="{{ url('/api/v1/docs/openapi.json') }}">/api/v1/docs/openapi.json</a> ·
            Markdown: <code>docs/API.md</code>
        </p>
    </div>
    <div id="swagger-ui"></div>

    <script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-bundle.js"></script>
    <script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-standalone-preset.js"></script>
    <script>
        window.ui = SwaggerUIBundle({
            url: @json(url('/api/v1/docs/openapi.json')),
            dom_id: '#swagger-ui',
            deepLinking: true,
            presets: [
                SwaggerUIBundle.presets.apis,
                SwaggerUIStandalonePreset
            ],
            layout: 'StandaloneLayout',
            persistAuthorization: true,
            tryItOutEnabled: true,
            requestInterceptor: (req) => {
                req.headers['Accept'] = 'application/json';
                return req;
            },
        });
    </script>
</body>
</html>
