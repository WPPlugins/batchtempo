<?php
/**
 * Batch list.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Frontend\DateText;
use BatchTempo\Free\Infrastructure\BatchRepository;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( \WP_List_Table::class ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Standard WordPress table with filters.
 */
final class BatchListTable extends \WP_List_Table {

	private const PER_PAGE = 20;

	/**
	 * Constructor.
	 *
	 * @param BatchRepository $batches Batches.
	 */
	public function __construct( private readonly BatchRepository $batches ) {
		parent::__construct(
			array(
				'singular' => 'batchtempo-batch',
				'plural'   => 'batchtempo-batches',
				'ajax'     => false,
			)
		);
	}

	/** Loads the page of rows. */
	public function prepare_items(): void {
		$found                 = $this->batches->search(
			array(
				'status'   => self::filter( 'status' ),
				'from'     => self::filter( 'from' ),
				'to'       => self::filter( 'to' ),
				'paged'    => $this->get_pagenum(),
				'per_page' => self::PER_PAGE,
			)
		);
		$this->items           = $found['items'];
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'batch' );
		$this->set_pagination_args(
			array(
				'total_items' => $found['total'],
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		$columns = array(
			'batch'      => __( 'Batch', 'batchtempo' ),
			'status'     => __( 'Status', 'batchtempo' ),
			'cutoff'     => __( 'Cutoff', 'batchtempo' ),
			'production' => __( 'Production', 'batchtempo' ),
			'dispatch'   => __( 'Dispatch', 'batchtempo' ),
			'delivery'   => __( 'Planned delivery', 'batchtempo' ),
			'orders'     => __( 'Orders', 'batchtempo' ),
			'units'      => __( 'Units', 'batchtempo' ),
		);
		/**
		 * Filters the columns of the batch list.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string,string> $columns Labels by column.
		 */
		return (array) apply_filters( 'batchtempo_batch_columns', $columns );
	}

	/**
	 * Cell content.
	 *
	 * @param array<string,mixed> $item        Row.
	 * @param string              $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		$batch = $item['batch'];
		switch ( $column_name ) {
			case 'batch':
				$review = $item['reviews'] ? '<br><span class="batchtempo-review">' . esc_html(
					/* translators: %s: number of order lines. */
					sprintf( _n( '%s line to review', '%s lines to review', $item['reviews'], 'batchtempo' ), number_format_i18n( $item['reviews'] ) )
				) . '</span>' : '';
				return sprintf( '<a class="row-title" href="%1$s">%2$s</a>%3$s', esc_url( AdminController::url( array( 'batch' => $batch->id ) ) ), esc_html( $batch->reference() ), $review );
			case 'status':
				return AdminController::status_badge( $batch->status );
			case 'cutoff':
				return esc_html( DateText::instant( $batch->cycle->cutoff, $batch->timezone ) );
			case 'production':
				return esc_html( DateText::date( $batch->cycle->production_date ) );
			case 'dispatch':
				return esc_html( DateText::date( $batch->cycle->dispatch_date ) );
			case 'delivery':
				return esc_html( $batch->cycle->delivery_date ? DateText::date( $batch->cycle->delivery_date ) : '—' );
			case 'orders':
				return esc_html( number_format_i18n( $item['orders'] ) );
			case 'units':
				return esc_html( Labels::qty( $item['units'] ) );
		}
		/**
		 * Filters the content of a column added by an add-on.
		 *
		 * @since 1.1.0
		 *
		 * @param string $html   HTML.
		 * @param string $column Column.
		 * @param Batch  $batch  Batch.
		 */
		return wp_kses_post( (string) apply_filters( 'batchtempo_batch_column', '', $column_name, $batch ) );
	}

	/**
	 * Filters.
	 *
	 * @param string $which Top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		echo '<div class="alignleft actions batchtempo-filters">';
		printf( '<label for="batchtempo-status">%s</label><select name="status" id="batchtempo-status"><option value="">%s</option>', esc_html__( 'Status', 'batchtempo' ), esc_html__( 'All statuses', 'batchtempo' ) );
		foreach ( BatchStatus::cases() as $status ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $status->value ), selected( self::filter( 'status' ), $status->value, false ), esc_html( Labels::status( $status ) ) );
		}
		echo '</select>';
		printf( '<label for="batchtempo-from">%1$s</label><input type="date" name="from" id="batchtempo-from" value="%2$s">', esc_html__( 'Dispatch from', 'batchtempo' ), esc_attr( self::filter( 'from' ) ) );
		printf( '<label for="batchtempo-to">%1$s</label><input type="date" name="to" id="batchtempo-to" value="%2$s">', esc_html_x( 'to', 'end of a date range', 'batchtempo' ), esc_attr( self::filter( 'to' ) ) );
		submit_button( __( 'Filter', 'batchtempo' ), '', '', false );
		echo '</div>';
	}

	/** Empty table. */
	public function no_items(): void {
		esc_html_e( 'No batches match. A batch is created when its first order arrives.', 'batchtempo' );
	}

	/**
	 * Reads a filter from the address. Read-only, so it needs no nonce.
	 *
	 * @param string $name Name.
	 */
	private static function filter( string $name ): string {
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}
