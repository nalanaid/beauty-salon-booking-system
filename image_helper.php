<?php
/**
 * Returns a valid image src for a service/sub-service/item.
 * If the image_path is empty or the file doesn't exist, returns a dynamic SVG placeholder URL.
 *
 * @param string|null $image_path  The stored image path from the database
 * @param string      $name        The service/item name (used for placeholder initials)
 * @param int         $w           Placeholder width  (default 500)
 * @param int         $h           Placeholder height (default 640)
 * @return string     Safe, escaped src attribute value
 */
function getServiceImage($image_path, $name = 'Service', $w = 500, $h = 640) {
    $path = trim((string)$image_path);
    if ($path !== '' && file_exists(__DIR__ . '/' . $path)) {
        return htmlspecialchars($path);
    }
    return 'assets/placeholder.php?name=' . urlencode($name) . '&w=' . (int)$w . '&h=' . (int)$h;
}
