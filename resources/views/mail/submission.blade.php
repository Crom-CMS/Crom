<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>{{ $form->title() }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e4e4e7;border-radius:8px;padding:24px;">
        <h1 style="margin:0 0 4px;font-size:18px;">{{ __('New submission: :form', ['form' => $form->title()]) }}</h1>
        <p style="margin:0 0 20px;font-size:13px;color:#71717a;">{{ $submission->date()->format('Y-m-d H:i') }}</p>

        <table role="presentation" style="width:100%;border-collapse:collapse;font-size:14px;">
            @foreach ($rows as $row)
                <tr>
                    <td style="padding:8px 12px 8px 0;vertical-align:top;font-weight:600;white-space:nowrap;border-top:1px solid #f4f4f5;">{{ $row['label'] }}</td>
                    <td style="padding:8px 0;vertical-align:top;white-space:pre-line;border-top:1px solid #f4f4f5;">{{ $row['value'] }}</td>
                </tr>
            @endforeach
        </table>

        @if ($form->storesSubmissions())
            <p style="margin:24px 0 0;font-size:13px;"><a href="{{ $url }}" style="color:#4f46e5;">{{ __('View in the control panel') }}</a></p>
        @endif
    </div>
</body>
</html>
