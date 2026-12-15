<?php
/**
 * Public functions other plugins may call. They are the documented way to read forms; see docs/API.md.
 *
 * @package WeaxenForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Published forms, each with its fields, for pickers in other plugins.
 *
 * @return array<int,array{id:int,title:string,fields:array<int,array{name:string,label:string,type:string}>}>
 */
function weaxen_forms_get_forms(): array {
	return \WeaxenForms\Forms::for_pickers();
}

/**
 * Whether Weaxen Forms is active and ready.
 *
 * @return bool
 */
function weaxen_forms_active(): bool {
	return defined( 'WXFO_VERSION' );
}
