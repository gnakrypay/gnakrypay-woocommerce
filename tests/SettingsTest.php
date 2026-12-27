<?php
namespace GnakryPay_Woo\Tests;

use GnakryPay_Woo\Reference;
use GnakryPay_Woo\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	private function consts( array $m ): callable {
		return static function ( string $n ) use ( $m ): ?string { return $m[ $n ] ?? null; };
	}

	public function test_test_mode_default_uses_test_key(): void {
		$s = new Settings( array( 'test_secret_key' => ' sk_test_abcdefghij ', 'live_secret_key' => 'sk_live_b' ), $this->consts( array() ) );
		$this->assertTrue( $s->is_test_mode() );
		$this->assertSame( 'sk_test_abcdefghij', $s->secret_key() );
		$this->assertTrue( $s->has_credentials() );
	}

	public function test_live_mode_uses_live_key(): void {
		$s = new Settings( array( 'testmode' => 'no', 'test_secret_key' => 'sk_test_a', 'live_secret_key' => 'sk_live_b' ), $this->consts( array() ) );
		$this->assertSame( 'sk_live_b', $s->secret_key() );
	}

	public function test_constant_overrides_option(): void {
		$s = new Settings( array( 'testmode' => 'no', 'live_secret_key' => 'sk_live_db' ), $this->consts( array( 'GNAKRYPAY_SECRET_KEY' => 'sk_live_const' ) ) );
		$this->assertSame( 'sk_live_const', $s->secret_key() );
	}

	public function test_single_live_constant_not_used_in_test_mode(): void {
		$s = new Settings( array( 'test_secret_key' => 'sk_test_db' ), $this->consts( array( 'GNAKRYPAY_SECRET_KEY' => 'sk_live_const' ) ) );
		$this->assertSame( 'sk_test_db', $s->secret_key() );
	}

	public function test_no_credentials(): void {
		$this->assertFalse( ( new Settings( array(), $this->consts( array() ) ) )->has_credentials() );
	}

	public function test_expiry_out_of_range_falls_back_to_default(): void {
		$this->assertSame( 30, ( new Settings( array(), $this->consts( array() ) ) )->link_expiry_minutes() );
		$this->assertSame( 30, ( new Settings( array( 'link_expiry' => '1' ), $this->consts( array() ) ) )->link_expiry_minutes() );
		$this->assertSame( 30, ( new Settings( array( 'link_expiry' => '99999' ), $this->consts( array() ) ) )->link_expiry_minutes() );
	}

	public function test_reference_format_and_uniqueness(): void {
		$a = Reference::build( '1042' );
		$this->assertMatchesRegularExpression( '/^WC-1042-[0-9a-f]{4}$/', $a );
		$this->assertNotSame( $a, Reference::build( '1042' ) );
	}

	public function test_headers_are_normalized(): void {
		$h = Reference::normalize_headers( array( 'x_gnakrypay_signature' => array( 'sha256=abc' ), 'X-GnakryPay-Event' => 'payment.success' ) );
		$this->assertSame( 'sha256=abc', $h['x-gnakrypay-signature'] );
		$this->assertSame( 'payment.success', $h['x-gnakrypay-event'] );
	}
}
