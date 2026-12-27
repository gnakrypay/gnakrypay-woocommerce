<?php
define( 'GNAKRYPAY_WOO_TESTING', true );
require __DIR__ . '/../vendor/autoload.php';
foreach ( array( 'Contracts', 'class-payment-applier', 'class-settings', 'class-reference', 'class-event-processor' ) as $f ) {
	require_once __DIR__ . '/../includes/' . $f . '.php';
}
require_once __DIR__ . '/Support/Fakes.php';
