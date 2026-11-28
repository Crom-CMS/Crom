<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Maintenance') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: ui-sans-serif, system-ui, sans-serif; background: #fafafa; color: #18181b; }
        main { max-width: 28rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.5rem; margin: 0 0 0.75rem; }
        p { margin: 0; color: #52525b; line-height: 1.5; }
    </style>
</head>
<body>
<main>
    <h1>{{ __('We’ll be right back') }}</h1>
    <p>{{ $message }}</p>
</main>
</body>
</html>
