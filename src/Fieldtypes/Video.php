<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

/**
 * Video URL (YouTube, Vimeo, or a direct file). Augments to embed metadata.
 */
class Video extends Fieldtype
{
    protected static string $handle = 'video';

    public static function description(): string
    {
        return 'A YouTube, Vimeo, or direct video URL.';
    }

    public function rules(): array
    {
        return ['nullable', 'string', 'max:500'];
    }

    public function process(mixed $value): mixed
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    public function preProcess(mixed $value): mixed
    {
        return is_string($value) ? $value : '';
    }

    public function augment(mixed $value): mixed
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $url = trim($value);
        $embed = $this->embedUrl($url);

        return [
            'url' => $url,
            'embed_url' => $embed,
            'provider' => $this->provider($url),
            'is_embed' => $embed !== $url,
        ];
    }

    private function provider(string $url): string
    {
        if (preg_match('#(youtube\.com|youtu\.be)#i', $url)) {
            return 'youtube';
        }
        if (preg_match('#vimeo\.com#i', $url)) {
            return 'vimeo';
        }

        return 'file';
    }

    private function embedUrl(string $url): string
    {
        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{6,})#', $url, $m)) {
            return 'https://www.youtube.com/embed/'.$m[1];
        }
        if (preg_match('#vimeo\.com/(?:video/)?(\d+)#', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return $url;
    }
}
