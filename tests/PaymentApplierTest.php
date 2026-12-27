<?php
namespace GnakryPay_Woo\Tests;

use Gnakry\GnakryPay\Model\Payment;
use GnakryPay_Woo\Payment_Applier;
use GnakryPay_Woo\Tests\Support\FakeLock;
use GnakryPay_Woo\Tests\Support\FakeOrder;
use GnakryPay_Woo\Tests\Support\NullLogger;
use PHPUnit\Framework\TestCase;

final class PaymentApplierTest extends TestCase {

	private function payment( string $status = 'SUCCESS', array $over = array() ): Payment {
		return Payment::fromArray( array_merge( array(
			'status' => 'success', 'payment_id' => 'GNK-PAY-1', 'amount' => '250000', 'fee' => '4750', 'net_amount' => '245250',
			'currency' => 'GNF', 'operator' => 'ORANGE_GN', 'reference' => 'WC-1042-a1b2', 'payment_status' => $status,
		), $over ) );
	}

	private function order(): FakeOrder {
		$o = new FakeOrder();
		$o->meta[ Payment_Applier::META_REFERENCE ] = 'WC-1042-a1b2';
		return $o;
	}

	private function applier( ?FakeLock $lock = null, string $after = 'processing' ): Payment_Applier {
		return new Payment_Applier( $lock ?? new FakeLock(), new NullLogger(), $after );
	}

	public function test_success_marks_order_paid(): void {
		$o = $this->order();
		$this->assertSame( Payment_Applier::APPLIED, $this->applier()->apply( $o, $this->payment(), 'ev1' ) );
		$this->assertTrue( $o->paid );
		$this->assertSame( 'GNK-PAY-1', $o->meta( Payment_Applier::META_PAYMENT ) );
	}

	public function test_duplicate_event_is_ignored(): void {
		$o = $this->order();
		$a = $this->applier();
		$a->apply( $o, $this->payment(), 'ev1' );
		$this->assertSame( Payment_Applier::DUPLICATE, $a->apply( $o, $this->payment(), 'ev1' ) );
		$this->assertSame( 1, $o->completed );
	}

	public function test_amount_mismatch_puts_on_hold(): void {
		$o = $this->order();
		$r = $this->applier()->apply( $o, $this->payment( 'SUCCESS', array( 'amount' => '1000' ) ), 'ev1' );
		$this->assertSame( Payment_Applier::MISMATCH, $r );
		$this->assertFalse( $o->paid );
		$this->assertSame( 'on-hold', $o->status );
		$this->assertSame( '1', $o->meta( Payment_Applier::META_TO_VERIFY ) );
	}

	public function test_reference_mismatch_puts_on_hold(): void {
		$o = $this->order();
		$r = $this->applier()->apply( $o, $this->payment( 'SUCCESS', array( 'reference' => 'WC-1042-zzzz' ) ), 'ev1' );
		$this->assertSame( Payment_Applier::MISMATCH, $r );
		$this->assertFalse( $o->paid );
	}

	public function test_currency_mismatch_puts_on_hold(): void {
		$o = $this->order();
		$r = $this->applier()->apply( $o, $this->payment( 'SUCCESS', array( 'currency' => 'XOF' ) ), 'ev1' );
		$this->assertSame( Payment_Applier::MISMATCH, $r );
	}

	public function test_missing_stored_reference_never_validates(): void {
		$o = new FakeOrder();
		$this->assertSame( Payment_Applier::MISMATCH, $this->applier()->apply( $o, $this->payment(), 'ev1' ) );
		$this->assertFalse( $o->paid );
	}

	public function test_failed_after_paid_never_downgrades(): void {
		$o = $this->order();
		$this->applier()->apply( $o, $this->payment(), 'ev1' );
		$this->applier()->apply( $o, $this->payment( 'FAILED' ), 'ev2' );
		$this->assertTrue( $o->paid );
		$this->assertSame( 'processing', $o->status );
	}

	public function test_failed_and_expired_statuses(): void {
		$o = $this->order();
		$this->applier()->apply( $o, $this->payment( 'FAILED' ), 'ev1' );
		$this->assertSame( 'failed', $o->status );
		$o2 = $this->order();
		$this->applier()->apply( $o2, $this->payment( 'EXPIRED' ), 'ev2' );
		$this->assertSame( 'cancelled', $o2->status );
	}

	public function test_non_final_status_ignored(): void {
		$o = $this->order();
		$this->assertSame( Payment_Applier::NOT_FINAL, $this->applier()->apply( $o, $this->payment( 'PENDING' ) ) );
		$this->assertSame( Payment_Applier::NOT_FINAL, $this->applier()->apply( $o, $this->payment( 'PROCESSING' ) ) );
		$this->assertFalse( $o->paid );
	}

	public function test_busy_when_lock_refused(): void {
		$lock = new FakeLock();
		$lock->refuse = true;
		$this->assertSame( Payment_Applier::BUSY, $this->applier( $lock )->apply( $this->order(), $this->payment() ) );
	}

	public function test_lock_is_released_even_after_exception(): void {
		$lock = new FakeLock();
		$o    = new class() extends FakeOrder {
			public function complete( string $t, string $n ): void { throw new \RuntimeException( 'boom' ); }
		};
		$o->meta[ Payment_Applier::META_REFERENCE ] = 'WC-1042-a1b2';
		try {
			$this->applier( $lock )->apply( $o, $this->payment() );
		} catch ( \RuntimeException $e ) {
		}
		$this->assertSame( array(), $lock->held );
	}

	public function test_completed_status_option(): void {
		$o = $this->order();
		$this->applier( null, 'completed' )->apply( $o, $this->payment(), 'ev1' );
		$this->assertSame( 'completed', $o->status );
	}
}
