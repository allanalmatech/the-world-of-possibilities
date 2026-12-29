<?php
require __DIR__ . '/app/bootstrap.php';
$d = row("SELECT d.*, a.published_on, a.category_id FROM documents d JOIN articles a ON a.document_id=d.id WHERE d.kind='article' AND d.slug=? AND d.status='published' AND a.published_on<=?", [input('slug'), now()]); $c = $d ? doc_content($d) : null;
if (!$c) { require __DIR__ . '/404.php'; exit; }
render_page('article', article_vars($d, $c));
