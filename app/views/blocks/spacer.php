<?php
// 间隔块：config.height 间隔高度 px
$height = (int)($cfg['height'] ?? 10);
if ($height <= 0) $height = 10;
?>
<div class="block-spacer" style="height:<?= $height ?>px;"></div>
