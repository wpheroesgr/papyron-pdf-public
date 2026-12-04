<?php
defined('ABSPATH') || exit;

$papyron_term = get_queried_object();

Papyron_Theme_Compat::open();
echo Papyron_Categories::render_library($papyron_term, array('context' => 'archive')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes each dynamic value.
Papyron_Theme_Compat::close();
