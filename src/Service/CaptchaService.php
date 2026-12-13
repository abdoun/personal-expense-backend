<?php

namespace App\Service;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class CaptchaService
{
    private const TTL = 300; // 5 minutes
    private const CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private $cache;

    public function __construct(CacheInterface $cache)
    {
        $this->cache = $cache;
    }

    /**
     * @return array{id:string,image:string}
     */
    public function generate(): array
    {
        $id = bin2hex(random_bytes(16));
        $code = '';
        $max = strlen(self::CHARS) - 1;
        for ($i = 0; $i < 5; $i++) {
            $code .= self::CHARS[random_int(0, $max)];
        }

        $this->cache->delete('captcha_' . $id);
        $this->cache->get('captcha_' . $id, function (ItemInterface $item) use ($code) {
            $item->expiresAfter(self::TTL);
            return ['code' => $code, 'ts' => time()];
        });

        return [
            'id' => $id,
            'image' => $this->renderSvg($code),
        ];
    }

    public function verify(?string $id, ?string $answer): bool
    {
        if (!$id || !$answer) {
            return false;
        }

        $key = 'captcha_' . $id;
        $item = $this->cache->getItem($key);
        if (!$item->isHit()) {
            return false;
        }

        $payload = $item->get();
        // One-time use.
        $this->cache->delete($key);

        $expected = is_array($payload) ? (string) ($payload['code'] ?? '') : (string) $payload;
        $ts = is_array($payload) ? (int) ($payload['ts'] ?? 0) : 0;
        if ($ts > 0 && (time() - $ts) < 2) {
            return false; // too fast
        }

        return hash_equals(strtoupper($expected), strtoupper(trim($answer)));
    }

    private function renderSvg(string $code): string
    {
        $width = 180;
        $height = 60;
        $chars = str_split($code);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '" viewBox="0 0 ' . $width . ' ' . $height . '">';
        $svg .= '<rect width="100%" height="100%" fill="#f4f6f8"/>';

        // noise lines
        for ($i = 0; $i < 6; $i++) {
            $x1 = random_int(0, $width); $y1 = random_int(0, $height);
            $x2 = random_int(0, $width); $y2 = random_int(0, $height);
            $shade = random_int(150, 210);
            $color = sprintf('rgb(%d,%d,%d)', $shade, $shade, $shade);
            $svg .= '<line x1="' . $x1 . '" y1="' . $y1 . '" x2="' . $x2 . '" y2="' . $y2 . '" stroke="' . $color . '" stroke-width="1"/>';
        }

        // noise dots
        for ($i = 0; $i < 40; $i++) {
            $cx = random_int(0, $width); $cy = random_int(0, $height);
            $shade = random_int(140, 200);
            $color = sprintf('rgb(%d,%d,%d)', $shade, $shade, $shade);
            $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="1" fill="' . $color . '"/>';
        }

        $x = 18;
        foreach ($chars as $char) {
            $angle = random_int(-25, 25);
            $y = random_int(34, 44);
            $size = random_int(26, 32);
            $r = random_int(20, 90); $g = random_int(40, 110); $b = random_int(80, 160);
            $color = sprintf('rgb(%d,%d,%d)', $r, $g, $b);
            $svg .= '<text x="' . $x . '" y="' . $y . '" font-size="' . $size . '" font-family="monospace" font-weight="700" fill="' . $color . '" transform="rotate(' . $angle . ' ' . $x . ' ' . $y . ')">' . htmlspecialchars($char, ENT_XML1) . '</text>';
            $x += random_int(28, 34);
        }

        $svg .= '</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
