<?php
/**
 * The game logo, as an SVG image so it looks the same on every device (the old text-based
 * version depended on each device's monospace font). The image is generated from the ANSI art in
 * tools/logo-art.html by tools/logo-to-svg.py.
 * Set $ih_logo_small before including it for the half-size version.
 */
if (!defined('ABSPATH')) exit;
?>
<div class="ih-logo-wrap<?php echo !empty($ih_logo_small) ? ' ih-logo-small' : ''; ?>">
<div class="ih-logo"><img src="<?php echo esc_url(IH_URL . 'assets/img/ih-logo.svg?ver=' . IH_VERSION); ?>" width="600" height="600" alt="Imperial Hackers Online" decoding="async"></div>
</div>
