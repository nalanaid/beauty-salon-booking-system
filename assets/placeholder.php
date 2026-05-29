<?php
/**
 * Dynamic Placeholder Image Generator for Lumière Studio
 * 
 * Generates a beautiful SVG placeholder with the service name initials
 * and a warm gradient background matching the studio's theme.
 * 
 * Usage: assets/placeholder.php?name=Service+Name&w=500&h=640
 */

header('Content-Type: image/svg+xml');
header('Cache-Control: public, max-age=86400');

$name = trim($_GET['name'] ?? 'Service');
$w = max(100, min(1200, (int)($_GET['w'] ?? 500)));
$h = max(100, min(1200, (int)($_GET['h'] ?? 640)));

// Generate initials (up to 2 letters)
$words = preg_split('/\s+/', $name);
$initials = '';
foreach ($words as $word) {
    $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    if (mb_strlen($initials) >= 2) break;
}
if ($initials === '') $initials = '?';

// Pick a color pair from the studio's warm palette based on name hash
$palettes = [
    ['#8B7355', '#A69279'], // warm bronze
    ['#9CAF88', '#B5C4A3'], // sage green
    ['#D4A5A5', '#E0BFBF'], // dusty rose
    ['#A8D8EA', '#C2E4F0'], // soft sky
    ['#D8B4E2', '#E3CBE9'], // lavender
    ['#736b66', '#8a827d'], // warm slate
    ['#B8A99A', '#D0C4B8'], // champagne
    ['#C6A882', '#D8C0A4'], // golden tan
];

$idx = crc32($name) % count($palettes);
if ($idx < 0) $idx += count($palettes);
$color1 = $palettes[$idx][0];
$color2 = $palettes[$idx][1];

$fontSize = min($w, $h) * 0.3;
$iconSize = min($w, $h) * 0.12;
$nameEsc = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES);
$initialsEsc = htmlspecialchars($initials, ENT_XML1 | ENT_QUOTES);

echo <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$color1}" stop-opacity="0.25"/>
      <stop offset="100%" stop-color="{$color2}" stop-opacity="0.4"/>
    </linearGradient>
    <linearGradient id="circle-bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$color1}" stop-opacity="0.3"/>
      <stop offset="100%" stop-color="{$color2}" stop-opacity="0.5"/>
    </linearGradient>
  </defs>
  <rect width="100%" height="100%" fill="#ede8e3"/>
  <rect width="100%" height="100%" fill="url(#bg)"/>
  <circle cx="{$w}%" cy="{$h}%" r="{$fontSize}" fill="url(#circle-bg)" opacity="0.15"/>
  <circle cx="50%" cy="42%" r="{$fontSize}" fill="url(#circle-bg)" opacity="0.12"/>
  <text x="50%" y="42%" text-anchor="middle" dominant-baseline="central" 
        font-family="'Georgia', 'Times New Roman', serif" font-size="{$fontSize}" 
        fill="{$color1}" opacity="0.7" font-weight="600" letter-spacing="4">
    {$initialsEsc}
  </text>
  <text x="50%" y="68%" text-anchor="middle" dominant-baseline="central"
        font-family="'Segoe UI', 'Helvetica', sans-serif" font-size="{$iconSize}"
        fill="#8a827d" opacity="0.6" font-weight="400" letter-spacing="1.5">
    {$nameEsc}
  </text>
  <line x1="35%" y1="56%" x2="65%" y2="56%" stroke="{$color1}" stroke-opacity="0.2" stroke-width="1"/>
</svg>
SVG;
