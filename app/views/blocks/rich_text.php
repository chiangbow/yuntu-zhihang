<?php
// 富文本块：config.bind_pkid 绑单页正文；否则输出静态 html
$bind = (string)($cfg['bind_pkid'] ?? '');
$body = (string)($cfg['html'] ?? '');
if ($bind !== '') {
    $page = Menu::find($bind);
    if ($page && !empty($page['newcontent'])) {
        $body = clean_old_html((string)$page['newcontent']);
    }
}
if (trim($body) === '') return;
?>
<div class="rich-text"><?= $body ?></div>
