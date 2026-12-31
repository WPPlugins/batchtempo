<?php
/**
 * REST API.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Frontend\ProductDates;
use BatchTempo\Free\Infrastructure\Batch;
use BatchTempo\Free\Infrastructure\Calendar;

/**
 * Routes under batchtempo/v1. Only availability is public.
 */
final class RestController {

	public const NS = 'batchtempo/v1';

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( private readonly Services $services ) {}

	/** Adds the hook. */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/** Registers the routes. */
	public function routes(): void {
		$id   = array(
			'type'     => 'integer',
			'minimum'  => 1,
			'required' => true,
		);
		$page = array(
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 20,
			),
		);
		$view = static fn(): bool => current_user_can( 'view_batchtempo_batches' );
		$edit = static fn(): bool => current_user_can( 'edit_batchtempo_batches' );
		$conf = static fn(): bool => current_user_can( 'manage_batchtempo' );

		register_rest_route(
			self::NS,
			'/availability/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'availability' ),
				'permission_callback' => '__return_true', // Same date that the public product page shows.
				'args'                => array( 'id' => $id ),
			)
		);
		register_rest_route(
			self::NS,
			'/calendars',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_calendars' ),
					'permission_callback' => $conf,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_calendar' ),
					'permission_callback' => $conf,
					'args'                => array(
						'enabled'  => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'schedule' => array(
							'type'                 => 'object',
							'required'             => true,
							'additionalProperties' => false,
							'properties'           => array(
								'anchor_date'       => array( 'type' => 'string' ),
								'interval_weeks'    => array( 'type' => 'integer' ),
								'cutoff_weekday'    => array( 'type' => 'integer' ),
								'cutoff_time'       => array( 'type' => 'string' ),
								'production_offset' => array( 'type' => 'integer' ),
								'dispatch_offset'   => array( 'type' => 'integer' ),
								'delivery_offset'   => array( 'type' => array( 'integer', 'null' ) ),
								'min_lead_days'     => array( 'type' => 'integer' ),
							),
						),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/batches',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_batches' ),
				'permission_callback' => $view,
				'args'                => $page + array(
					'status' => array(
						'type' => 'string',
						'enum' => array_column( BatchStatus::cases(), 'value' ),
					),
					'from'   => array(
						'type'    => 'string',
						'pattern' => '^\d{4}-\d{2}-\d{2}$',
					),
					'to'     => array(
						'type'    => 'string',
						'pattern' => '^\d{4}-\d{2}-\d{2}$',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/batches/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_batch' ),
				'permission_callback' => $view,
				'args'                => array( 'id' => $id ),
			)
		);
		register_rest_route(
			self::NS,
			'/batches/(?P<id>\d+)/orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_batch_orders' ),
				'permission_callback' => $view,
				'args'                => $page + array( 'id' => $id ),
			)
		);
		register_rest_route(
			self::NS,
			'/batches/(?P<id>\d+)/status',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_status' ),
				'permission_callback' => $edit,
				'args'                => array(
					'id'     => $id,
					'status' => array(
						'type'     => 'string',
						'enum'     => array_column( BatchStatus::cases(), 'value' ),
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/reschedule',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reschedule' ),
				'permission_callback' => static fn( \WP_REST_Request $request ): bool => current_user_can( 'edit_batchtempo_batches' ) && current_user_can( 'edit_shop_order', absint( $request['order_id'] ) ),
				'args'                => array(
					'order_id'  => $id,
					'item_id'   => $id,
					'cycle_key' => array(
						'type'      => 'string',
						'maxLength' => 64,
						'required'  => true,
					),
				),
			)
		);
	}

	/**
	 * Next date of a published product.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function availability( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$product = wc_get_product( (int) $request['id'] );
		$parent  = $product instanceof \WC_Product_Variation ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $product instanceof \WC_Product || ! $parent || 'publish' !== $product->get_status() || 'publish' !== $parent->get_status() || post_password_required( $parent->get_id() ) ) {
			return new \WP_Error( 'batchtempo_product_not_found', __( 'The product does not exist.', 'batchtempo' ), array( 'status' => 404 ) );
		}
		$response = new \WP_REST_Response( ( new ProductDates( $this->services ) )->state( $product ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/** Calendars. */
	public function get_calendars(): \WP_REST_Response {
		$base = $this->services->calendars->base();
		return new \WP_REST_Response( $base ? array( $this->calendar_data( $base ) ) : array() );
	}

	/**
	 * Saves the base calendar.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function save_calendar( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$calendar = $this->services->calendar_service->save( (array) $request['schedule'], (bool) $request['enabled'] );
		return is_wp_error( $calendar ) ? $calendar : new \WP_REST_Response( $this->calendar_data( $calendar ) );
	}

	/**
	 * Batches.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_batches( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->services->batches->search(
			array(
				'status'   => (string) $request['status'],
				'from'     => (string) $request['from'],
				'to'       => (string) $request['to'],
				'paged'    => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
			)
		);
		return $this->paged( array_map( fn( array $item ): array => $this->batch_data( $item['batch'], $item ), $found['items'] ), $found['total'], (int) $request['per_page'] );
	}

	/**
	 * One batch, with units per product.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_batch( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$batch = $this->services->batches->find( (int) $request['id'] );
		if ( ! $batch ) {
			return $this->batch_not_found();
		}
		$data             = $this->batch_data( $batch, $this->services->batches->totals( $batch->id ) );
		$data['products'] = array_map(
			static fn( array $row ): array => array(
				'product_id'   => (int) $row['product_id'],
				'variation_id' => (int) $row['variation_id'],
				'confirmed'    => (float) $row['confirmed'],
				'pending'      => (float) $row['pending'],
			),
			$this->services->assignments->products( $batch->id )
		);
		return new \WP_REST_Response( $data );
	}

	/**
	 * Order lines of a batch. No customer data.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function get_batch_orders( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! $this->services->batches->find( (int) $request['id'] ) ) {
			return $this->batch_not_found();
		}
		$found = $this->services->assignments->for_batch( (int) $request['id'], (int) $request['page'], (int) $request['per_page'] );
		$items = array_map(
			static fn( array $row ): array => array(
				'order_id'      => (int) $row['order_id'],
				'order_item_id' => (int) $row['order_item_id'],
				'product_id'    => (int) $row['product_id'],
				'variation_id'  => (int) $row['variation_id'],
				'quantity'      => (float) $row['qty'],
				'status'        => $row['status'],
				'review_reason' => $row['review_reason'],
			),
			$found['items']
		);
		return $this->paged( $items, $found['total'], (int) $request['per_page'] );
	}

	/**
	 * Changes the status of a batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function set_status( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = $this->services->transitions->transition( (int) $request['id'], BatchStatus::from( $request['status'] ), $this->services->clock->request_now() );
		return is_wp_error( $result ) ? $result : $this->get_batch( $request );
	}

	/**
	 * Moves an order line.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function reschedule( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$order = wc_get_order( (int) $request['order_id'] );
		$item  = $order instanceof \WC_Order ? $order->get_item( (int) $request['item_id'] ) : false;
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return new \WP_Error( 'batchtempo_line_not_found', __( 'The order line does not exist.', 'batchtempo' ), array( 'status' => 404 ) );
		}
		$batch = $this->services->assignment->reschedule( $order, $item, (string) $request['cycle_key'], $this->services->clock->request_now() );
		if ( is_wp_error( $batch ) ) {
			$batch->add_data( array( 'status' => 409 ) );
			return $batch;
		}
		return new \WP_REST_Response( $this->batch_data( $batch, $this->services->batches->totals( $batch->id ) ) );
	}

	/** Standard 404. */
	private function batch_not_found(): \WP_Error {
		return new \WP_Error( 'batchtempo_batch_not_found', __( 'The batch does not exist.', 'batchtempo' ), array( 'status' => 404 ) );
	}

	/**
	 * Calendar for output.
	 *
	 * @param Calendar $calendar Calendar.
	 * @return array<string,mixed>
	 */
	private function calendar_data( Calendar $calendar ): array {
		return array(
			'id'       => $calendar->id,
			'enabled'  => $calendar->enabled,
			'revision' => $calendar->revision,
			'schedule' => $calendar->schedule->to_array(),
		);
	}

	/**
	 * Batch for output.
	 *
	 * @param Batch               $batch  Batch.
	 * @param array<string,mixed> $totals Totals.
	 * @return array<string,mixed>
	 */
	private function batch_data( Batch $batch, array $totals ): array {
		return array(
			'id'              => $batch->id,
			'uuid'            => $batch->uuid,
			'calendar_id'     => $batch->calendar_id,
			'status'          => $batch->status->value,
			'cutoff_utc'      => $batch->cycle->cutoff_utc()->format( 'Y-m-d\TH:i:s\Z' ),
			'timezone'        => $batch->timezone,
			'production_date' => $batch->cycle->production_date,
			'dispatch_date'   => $batch->cycle->dispatch_date,
			'delivery_date'   => $batch->cycle->delivery_date,
			'units'           => (float) $totals['units'],
			'orders'          => (int) $totals['orders'],
			'reviews'         => (int) $totals['reviews'],
		);
	}

	/**
	 * List response with the usual paging headers.
	 *
	 * @param list<array<string,mixed>> $items    Items.
	 * @param int                       $total    Total.
	 * @param int                       $per_page Page size.
	 */
	private function paged( array $items, int $total, int $per_page ): \WP_REST_Response {
		$response = new \WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / max( 1, $per_page ) ) );
		return $response;
	}
}
