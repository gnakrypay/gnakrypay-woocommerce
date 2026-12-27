<?php
namespace GnakryPay_Woo\Tests\Support;

use GnakryPay_Woo\Lock;
use GnakryPay_Woo\Logger_Port;
use GnakryPay_Woo\Order_Port;
use GnakryPay_Woo\Order_Repository;

class FakeOrder implements Order_Port {
	public $id = 1042; public $total = 250000; public $currency = 'GNF'; public $status = 'pending'; public $paid = false;
	public $meta = array(); public $notes = array(); public $saves = 0; public $completed = 0;
	public function id(): int { return $this->id; }
	public function total_int(): int { return $this->total; }
	public function currency(): string { return $this->currency; }
	public function status(): string { return $this->status; }
	public function is_paid(): bool { return $this->paid; }
	public function meta( string $key ): string { return $this->meta[ $key ] ?? ''; }
	public function set_meta( string $key, string $value ): void { $this->meta[ $key ] = $value; }
	public function set_status( string $status, string $note ): void { $this->status = $status; $this->notes[] = $note; }
	public function complete( string $transaction_id, string $note ): void { $this->paid = true; $this->status = 'processing'; $this->completed++; $this->notes[] = $note; }
	public function add_note( string $note ): void { $this->notes[] = $note; }
	public function save(): void { $this->saves++; }
}

final class FakeLock implements Lock {
	public $held = array(); public $refuse = false;
	public function acquire( int $order_id ): bool { if ( $this->refuse || isset( $this->held[ $order_id ] ) ) { return false; } $this->held[ $order_id ] = true; return true; }
	public function release( int $order_id ): void { unset( $this->held[ $order_id ] ); }
}

final class NullLogger implements Logger_Port {
	public $lines = array();
	public function log( string $level, string $message, array $context = array() ): void { $this->lines[] = array( $level, $message ); }
}

final class FakeRepo implements Order_Repository {
	/** @var FakeOrder[] */
	public $orders = array();
	public function find_by_reference( string $reference ): ?\GnakryPay_Woo\Order_Port {
		foreach ( $this->orders as $o ) { if ( $o->meta( 'x_gnakrypay_reference' ) === $reference || $o->meta( \GnakryPay_Woo\Payment_Applier::META_REFERENCE ) === $reference ) { return $o; } }
		return null;
	}
	public function find_by_id( int $id ): ?\GnakryPay_Woo\Order_Port { foreach ( $this->orders as $o ) { if ( $o->id === $id ) { return $o; } } return null; }
	public function pending_for_reconcile( int $limit ): array { return array_slice( array_values( array_filter( $this->orders, static function ( $o ) { return ! $o->paid; } ) ), 0, $limit ); }
}
