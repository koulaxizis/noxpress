<?php
/**
 * Cookie Choices — wrapper template before WordPress 6.9 (CKC_Block::wrap).
 * WordPress includes it in place of the theme's template; the theme's
 * template is included here, at file scope, so it keeps the global scope it
 * expects. Fast Pages wraps this one, so the page it stores is held back.
 */

defined( 'ABSPATH' ) || exit;

CKC_Block::begin();
include CKC_Block::template();
CKC_Block::end();
