<?php
namespace GnakryPay_Woo\Tests;

use Gnakry\GnakryPay\GnakryPay;
use Gnakry\GnakryPay\Http\Request;
use Gnakry\GnakryPay\Http\Response;
use Gnakry\GnakryPay\Http\Transport;
use GnakryPay_Woo\Event_Processor;
use GnakryPay_Woo\Payment_Applier;
use GnakryPay_Woo\Tests\Support\FakeLock;
use GnakryPay_Woo\Tests\Support\FakeOrder;
use GnakryPay_Woo\Tests\Support\FakeRepo;
use GnakryPay_Woo\Tests\Support\NullLogger;
use PHPUnit\Framework\TestCase;

final class QueueTransport implements Transport {
	public $queue = array(); public $count = 0;
	public function send( Request $request ): Response {
		$this->count++;
		$r = array_shift( $this->queue );
		if ( $r instanceof \Throwable ) { throw $r; }
		return $r;
	}
}

final class EventProcessorTest extends TestCase {
	private const SECRET = 'whsec_test_123456';

	private function payload( string $status = 'SUCCESS', array $over = array() ): array {
		return array_merge( array(
			'status' => 'success', 'payment_id' => 'GNK-PAY-1', 'amount' => '250000', 'fee' => '4750', 'net_amount' => '245250',
			'currency' => 'GNF', 'operator' => 'ORANGE_GN', 'reference' => 'WC-1042-a1b2', 'payment_status' => $status, 'environment' => 'TEST',
		), $over );
	}

	private function build( QueueTransport $t, FakeRepo $repo ): Event_Processor {
		$gp = new GnakryPay( array( 'secret_key' => 'sk_test_abcdef123456', 'webhook_secret' => self::SECRET, 'max_retries' => 0 ), $t );
		$l  = new NullLogger();
		return new Event_Processor( $gp, $repo, new Payment_Applier( new FakeLock(), $l ), $l );
	}

	private function repo(): FakeRepo {
		$r = new FakeRepo();
		$o = new FakeOrder();
		$o->meta[ Payment_Applier::META_REFERENCE ] = 'WC-1042-a1b2';
		$r->orders[] = $o;
		return $r;
	}

	private function headers( string $body, string $event = 'payment.success', string $secret = self::SECRET ): array {
		return array( 'x_gnakrypay_signature' => array( 'sha256=' . hash_hmac( 'sha256', $body, $secret ) ), 'x_gnakrypay_event' => array( $event ) );
	}

	public function test_receive_accepts_valid_signature(): void {
		$body = json_encode( $this->payload() );
		$p    = $this->build( new QueueTransport(), $this->repo() );
		list( $status, $task ) = $p->receive( $body, $this->headers( $body ) );
		$this->assertSame( 200, $status );
		$this->assertSame( 'GNK-PAY-1', $task['payment_id'] );
	}

	public function test_receive_rejects_bad_signature(): void {
		$body = json_encode( $this->payload() );
		$p    = $this->build( new QueueTransport(), $this->repo() );
		list( $status, $task ) = $p->receive( $body, $this->headers( $body, 'payment.success', 'autre_secret_123' ) );
		$this->assertSame( 400, $status );
		$this->assertNull( $task );
	}

	public function test_receive_rejects_tampered_body(): void {
		$body = json_encode( $this->payload() );
		$h    = $this->headers( $body );
		$p    = $this->build( new QueueTransport(), $this->repo() );
		list( $status ) = $p->receive( str_replace( '250000', '100', $body ), $h );
		$this->assertSame( 400, $status );
	}

	public function test_process_rereads_payment_and_ignores_forged_body(): void {
		// Le serveur dit EXPIRED alors que le webhook annonçait SUCCESS : c'est la relecture qui compte.
		$t = new QueueTransport();
		$t->queue[] = new Response( 200, array(), json_encode( $this->payload( 'EXPIRED' ) ) );
		$repo = $this->repo();
		$r    = $this->build( $t, $repo )->process( 'GNK-PAY-1', 'k1' );
		$this->assertSame( Payment_Applier::APPLIED, $r );
		$this->assertFalse( $repo->orders[0]->paid );
		$this->assertSame( 'cancelled', $repo->orders[0]->status );
	}

	public function test_process_success_marks_paid(): void {
		$t = new QueueTransport();
		$t->queue[] = new Response( 200, array(), json_encode( $this->payload() ) );
		$repo = $this->repo();
		$this->build( $t, $repo )->process( 'GNK-PAY-1', 'k1' );
		$this->assertTrue( $repo->orders[0]->paid );
	}

	public function test_process_unknown_order(): void {
		$t = new QueueTransport();
		$t->queue[] = new Response( 200, array(), json_encode( $this->payload( 'SUCCESS', array( 'reference' => 'WC-9-ffff' ) ) ) );
		$this->assertSame( 'unknown_order', $this->build( $t, $this->repo() )->process( 'GNK-PAY-1', 'k1' ) );
	}

	public function test_metadata_fallback_requires_matching_reference(): void {
		$t = new QueueTransport();
		$t->queue[] = new Response( 200, array(), json_encode( $this->payload( 'SUCCESS', array( 'reference' => 'WC-1042-evil', 'metadata' => array( 'order_id' => '1042' ) ) ) ) );
		$repo = $this->repo();
		$this->assertSame( 'unknown_order', $this->build( $t, $repo )->process( 'GNK-PAY-1', 'k1' ) );
		$this->assertFalse( $repo->orders[0]->paid );
	}

	public function test_process_propagates_api_failure_for_retry(): void {
		$t = new QueueTransport();
		$t->queue[] = new Response( 500, array(), json_encode( array( 'status' => 'error', 'code' => 'INTERNAL_ERROR', 'message' => 'x' ) ) );
		$this->expectException( \Gnakry\GnakryPay\Exception\GnakryPayException::class );
		$this->build( $t, $this->repo() )->process( 'GNK-PAY-1', 'k1' );
	}
}
