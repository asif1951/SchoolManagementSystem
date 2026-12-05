<?php

namespace App\Services\IdCards;

use Illuminate\Validation\ValidationException;

/**
 * A card design comes from the browser, so nothing in it is trusted: only known kinds of element with known
 * properties are kept, numbers are held inside limits, colours must be hex and pictures must be our own uploads.
 */
class CardLayout
{
    public const ELEMENTS = ['text', 'image', 'shape', 'qr'];
    public const FONTS = ['figtree', 'poppins', 'montserrat', 'roboto', 'oswald', 'playfair', 'merriweather', 'great-vibes', 'hind-siliguri', 'noto-serif-bengali', 'serif', 'mono'];
    public const SOURCES = ['photo', 'logo', 'upload'];
    private const MAX_ELEMENTS = 60;

    public function clean(array $in): array
    {
        $front = $this->side($in['front'] ?? []);

        if (! $front['elements']) {
            throw ValidationException::withMessages(['layout' => 'The front of the card has nothing on it.']);
        }

        return [
            'orientation' => ($in['orientation'] ?? '') === 'landscape' ? 'landscape' : 'portrait',
            'radius'      => $this->num($in['radius'] ?? 0, 0, 120),
            'borderWidth' => $this->num($in['borderWidth'] ?? 0, 0, 40),
            'borderColor' => $this->color($in['borderColor'] ?? null, '#cbd5e1'),
            'front'       => $front,
            'back'        => $this->side($in['back'] ?? []) + ['enabled' => (bool) ($in['back']['enabled'] ?? false)],
        ];
    }

    private function side(mixed $side): array
    {
        $side = is_array($side) ? $side : [];
        $bg = is_array($side['bg'] ?? null) ? $side['bg'] : [];
        $elements = is_array($side['elements'] ?? null) ? array_values($side['elements']) : [];

        if (count($elements) > self::MAX_ELEMENTS) {
            throw ValidationException::withMessages(['layout' => 'A card side can hold at most ' . self::MAX_ELEMENTS . ' elements.']);
        }

        return [
            'bg' => [
                'color'        => $this->color($bg['color'] ?? null, '#ffffff'),
                'color2'       => $this->color($bg['color2'] ?? null, ''),
                'angle'        => $this->num($bg['angle'] ?? 180, 0, 360),
                'image'        => $this->upload($bg['image'] ?? null),
                'imageOpacity' => $this->num($bg['imageOpacity'] ?? 1, 0, 1),
            ],
            'elements' => array_values(array_filter(array_map(fn ($e, $i) => $this->element($e, $i), $elements, array_keys($elements)))),
        ];
    }

    private function element(mixed $e, int $i): ?array
    {
        if (! is_array($e) || ! in_array($e['type'] ?? null, self::ELEMENTS, true)) {
            return null;
        }

        $out = [
            'id'          => preg_match('/^[A-Za-z0-9_-]{1,24}$/', (string) ($e['id'] ?? '')) ? (string) $e['id'] : 'el' . $i,
            'type'        => $e['type'],
            'x'           => $this->num($e['x'] ?? 0, -900, 1800),
            'y'           => $this->num($e['y'] ?? 0, -1800, 1800),
            'w'           => $this->num($e['w'] ?? 100, 2, 1800),
            'h'           => $this->num($e['h'] ?? 40, 2, 1800),
            'rotate'      => $this->num($e['rotate'] ?? 0, -360, 360),
            'opacity'     => $this->num($e['opacity'] ?? 1, 0, 1),
            'locked'      => (bool) ($e['locked'] ?? false),
            'hidden'      => (bool) ($e['hidden'] ?? false),
            'radius'      => $this->num($e['radius'] ?? 0, 0, 900),
            'borderWidth' => $this->num($e['borderWidth'] ?? 0, 0, 60),
            'borderColor' => $this->color($e['borderColor'] ?? null, '#000000'),
            'bg'          => $this->color($e['bg'] ?? null, ''),
        ];

        return array_merge($out, match ($e['type']) {
            'text' => [
                'text'          => mb_substr((string) ($e['text'] ?? ''), 0, 500),
                'font'          => in_array($e['font'] ?? null, self::FONTS, true) ? $e['font'] : 'figtree',
                'size'          => $this->num($e['size'] ?? 24, 6, 200),
                'weight'        => (int) $this->num($e['weight'] ?? 400, 100, 900),
                'italic'        => (bool) ($e['italic'] ?? false),
                'underline'     => (bool) ($e['underline'] ?? false),
                'uppercase'     => (bool) ($e['uppercase'] ?? false),
                'shrink'        => (bool) ($e['shrink'] ?? false),
                'wrap'          => (bool) ($e['wrap'] ?? false),                  // a paragraph: shrunk with its line breaks
                'needs'         => preg_match('/^[a-z_]{1,30}$/', (string) ($e['needs'] ?? '')) ? (string) $e['needs'] : '',   // a label shown only with this detail
                'color'         => $this->color($e['color'] ?? null, '#111827'),
                'align'         => in_array($e['align'] ?? null, ['left', 'center', 'right'], true) ? $e['align'] : 'left',
                'valign'        => in_array($e['valign'] ?? null, ['top', 'middle', 'bottom'], true) ? $e['valign'] : 'middle',
                'lineHeight'    => $this->num($e['lineHeight'] ?? 1.25, 0.8, 3),
                'letterSpacing' => $this->num($e['letterSpacing'] ?? 0, -5, 40),
            ],
            'image' => [
                'source' => in_array($e['source'] ?? null, self::SOURCES, true) ? $e['source'] : 'upload',
                'src'    => $this->upload($e['src'] ?? null),
                'fit'    => ($e['fit'] ?? '') === 'contain' ? 'contain' : 'cover',
            ],
            'shape' => [
                'bg2'   => $this->color($e['bg2'] ?? null, ''),
                'angle' => $this->num($e['angle'] ?? 180, 0, 360),
            ],
            'qr' => [
                'color' => $this->color($e['color'] ?? null, '#000000'),
            ],
        });
    }

    private function num(mixed $v, float $min, float $max): float|int
    {
        $n = is_numeric($v) ? (float) $v : $min;
        $n = round(max($min, min($max, $n)), 2);

        return $n == (int) $n ? (int) $n : $n;
    }

    private function color(mixed $v, string $fallback): string
    {
        return is_string($v) && preg_match('/^#([0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $v) ? strtolower($v) : $fallback;
    }

    /** only a picture uploaded through the ID card screens: never an outside address */
    private function upload(mixed $v): string
    {
        return is_string($v) && preg_match('#^idcards/[A-Za-z0-9]{40}\.png$#', $v) ? $v : '';
    }
}
