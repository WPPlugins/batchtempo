<?php
/**
 * Admin markup.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Admin;

use BatchTempo\Free\Application\Commitment;
use BatchTempo\Free\Domain\BatchStatus;
use BatchTempo\Free\Domain\Schedule;
use BatchTempo\Free\Frontend\DateText;
use BatchTempo\Free\Infrastructure\Batch;
use BatchTempo\Free\Infrastructure\Calendar;
use BatchTempo\Free\Infrastructure\Settings;
use BatchTempo\Free\Services;

/**
 * Prints each view. AdminController has already checked the permissions.
 */
final class Pages {

	private const PER_PAGE = 20;

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( private readonly Services $services ) {}

	/** Start page: what the plugin does, the batch that is taking orders, and what Pro adds. */
	public function home(): void {
		$this->header( 'home', 'BatchTempo' );
		$calendar = $this->services->calendars->base();
		echo '<div class="batchtempo-hero"><img src="' . esc_url( plugins_url( 'assets/images/logo-dark.svg', BATCHTEMPO_FILE ) ) . '" alt="" width="231" height="44">';
		echo '<h2>' . esc_html__( 'Every batch. Right on time.', 'batchtempo' ) . '</h2>';
		echo '<p>' . esc_html__( 'You set the pace once. Each order goes to its batch, shoppers see the planned date before they pay, and you know how many units to make.', 'batchtempo' ) . '</p>';
		if ( $calendar && $calendar->enabled ) {
			printf( '<p><a class="button batchtempo-cta" href="%1$s">%2$s</a></p>', esc_url( AdminController::url( array( 'tab' => 'batches' ) ) ), esc_html__( 'Go to batches', 'batchtempo' ) );
		}
		echo '</div>';
		$this->current( $calendar );
		/**
		 * Fires on the start page, after the next batch.
		 *
		 * @since 1.1.0
		 *
		 * @param Pages $pages Shared markup.
		 */
		do_action( 'batchtempo_home', $this );
		if ( AdminController::shows_pro() ) {
			$this->pro_offer();
		}
	}

	/** Batch list, with the next batch on top. */
	public function batches(): void {
		$this->header( 'batches' );
		$this->current( $this->services->calendars->base() );
		$table = new BatchListTable( $this->services->batches );
		$table->prepare_items();
		echo '<h2>' . esc_html__( 'All batches', 'batchtempo' ) . '</h2><form method="get"><input type="hidden" name="page" value="' . esc_attr( AdminController::PAGE ) . '"><input type="hidden" name="tab" value="batches">';
		$table->display();
		echo '</form>';
	}

	/**
	 * The next batch, or how to start when there is no calendar.
	 *
	 * @param Calendar|null $calendar Calendar.
	 */
	private function current( ?Calendar $calendar ): void {
		if ( $calendar && $calendar->enabled ) {
			$this->next_batch( $calendar );
			return;
		}
		echo '<div class="batchtempo-panel"><h2>' . esc_html( $calendar ? __( 'The calendar is off', 'batchtempo' ) : __( 'Set up your first calendar', 'batchtempo' ) ) . '</h2>';
		echo '<p>' . esc_html__( 'Choose when each batch closes, is produced and is dispatched. New orders are then assigned to a batch, and shoppers see the date.', 'batchtempo' ) . '</p>';
		if ( current_user_can( 'manage_batchtempo' ) ) {
			printf( '<p><a class="button button-primary" href="%1$s">%2$s</a></p>', esc_url( AdminController::url( array( 'tab' => 'calendar' ) ) ), esc_html__( 'Configure calendar', 'batchtempo' ) );
		}
		echo '</div>';
	}

	/** Invitation to Pro on the start page. Information only: nothing here is a locked control. */
	private function pro_offer(): void {
		$benefits = array(
			array( __( 'A calendar for each product', 'batchtempo' ), __( 'Bread every week, special orders once a month. Each product or category follows its own pace.', 'batchtempo' ) ),
			array( __( 'A limit for each batch', 'batchtempo' ), __( 'Set how many units or orders you can make. When a batch is full, new orders go to the next one.', 'batchtempo' ) ),
			array( __( 'Holidays without surprises', 'batchtempo' ), __( 'Mark the days you close. The dates shoppers see already take them into account.', 'batchtempo' ) ),
		);
		echo '<section class="batchtempo-panel batchtempo-pro" aria-labelledby="batchtempo-pro-title"><p class="batchtempo-eyebrow">BatchTempo Pro</p>';
		echo '<h2 id="batchtempo-pro-title">' . esc_html__( 'Is one calendar no longer enough?', 'batchtempo' ) . '</h2><ul class="batchtempo-benefits">';
		foreach ( $benefits as $benefit ) {
			printf( '<li><h3>%1$s</h3><p>%2$s</p></li>', esc_html( $benefit[0] ), esc_html( $benefit[1] ) );
		}
		echo '</ul><div class="batchtempo-actions">';
		$this->pro_link();
		printf( '<a href="%1$s">%2$s</a></div>', esc_url( AdminController::url( array( 'tab' => 'pro' ) ) ), esc_html__( 'Compare Free and Pro', 'batchtempo' ) );
		echo '<p class="description">' . esc_html__( 'Pro is a separate paid add-on. What you use now stays free.', 'batchtempo' ) . '</p></section>';
	}

	/** Button to the page about Pro. */
	private function pro_link(): void {
		printf( '<a class="button batchtempo-cta" href="%1$s" target="_blank" rel="noopener">%2$s <span class="screen-reader-text">%3$s</span></a>', esc_url( AdminController::PRO_URL ), esc_html__( 'Discover BatchTempo Pro', 'batchtempo' ), esc_html__( '(opens in a new tab)', 'batchtempo' ) );
	}

	/** What is free and what Pro adds. Information only: nothing here is a locked control. */
	public function pro(): void {
		$this->header( 'pro' );
		$rows = array(
			array( __( 'Calendars', 'batchtempo' ), __( 'One for the whole store, every week or every two weeks', 'batchtempo' ), __( 'Several, per product, variation or category, and monthly cycles', 'batchtempo' ) ),
			array( __( 'Holidays and closures', 'batchtempo' ), __( 'Cancel a batch by hand', 'batchtempo' ), __( 'Plan special dates and closed days in advance', 'batchtempo' ) ),
			array( __( 'Capacity', 'batchtempo' ), __( 'No limit on orders or units', 'batchtempo' ), __( 'Set a maximum per batch. When it is full, orders go to the next one', 'batchtempo' ) ),
			array( __( 'Production', 'batchtempo' ), __( 'Units per product in each batch', 'batchtempo' ), __( 'Manufacturing panel, printable sheet and CSV export', 'batchtempo' ) ),
			array( __( 'Date changes', 'batchtempo' ), __( 'One order line at a time, with history', 'batchtempo' ), __( 'Many orders at once, with a notice to customers', 'batchtempo' ) ),
		);
		echo '<div class="batchtempo-panel"><h2>' . esc_html__( 'When one calendar is not enough', 'batchtempo' ) . '</h2>';
		echo '<p>' . esc_html__( 'BatchTempo Pro is a separate add-on with a paid annual license. The free plugin has no limits on products, orders or batches, and it does not need Pro.', 'batchtempo' ) . '</p>';
		echo '<div class="batchtempo-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Free and Pro', 'batchtempo' ) . '"><table class="widefat striped"><thead><tr><td></td><th scope="col">' . esc_html__( 'Free, what you have now', 'batchtempo' ) . '</th><th scope="col">' . esc_html__( 'Pro adds', 'batchtempo' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td><td>%3$s</td></tr>', esc_html( $row[0] ), esc_html( $row[1] ), esc_html( $row[2] ) );
		}
		echo '</tbody></table></div>';
		echo '<p>';
		$this->pro_link();
		echo '</p></div>';
	}

	/**
	 * Detail of a batch.
	 *
	 * @param int    $id      Batch ID.
	 * @param string $section products, orders or history.
	 * @param int    $paged   Page.
	 */
	public function batch( int $id, string $section, int $paged ): void {
		$batch = $this->services->batches->find( $id );
		$this->header( 'batches', $batch ? /* translators: %s: batch reference. */ sprintf( __( 'Batch %s', 'batchtempo' ), $batch->reference() ) : '' );
		if ( ! $batch ) {
			echo '<p>' . esc_html__( 'The batch does not exist.', 'batchtempo' ) . '</p>';
			return;
		}
		$totals = $this->services->batches->totals( $id );
		echo '<div class="batchtempo-panel"><p>' . wp_kses_post( AdminController::status_badge( $batch->status ) ) . '</p>';
		$this->facts( $batch->cycle, $batch->timezone, $totals );
		/**
		 * Fires under the dates of a batch.
		 *
		 * @since 1.1.0
		 *
		 * @param int                          $calendar_id Calendar ID.
		 * @param \BatchTempo\Free\Domain\Cycle $cycle       Dates.
		 * @param Batch|null                   $batch       Batch, or null while it has no orders.
		 */
		do_action( 'batchtempo_batch_panel', $batch->calendar_id, $batch->cycle, $batch );
		if ( current_user_can( 'edit_batchtempo_batches' ) ) {
			$this->transitions( $batch );
		}
		echo '</div>';

		$sections = array(
			'products' => __( 'Products', 'batchtempo' ),
			'orders'   => __( 'Orders', 'batchtempo' ),
			'history'  => __( 'History', 'batchtempo' ),
		);
		$section  = isset( $sections[ $section ] ) ? $section : 'products';
		echo '<ul class="subsubsub">';
		foreach ( $sections as $key => $label ) {
			$count = 'orders' === $key && $totals['reviews'] ? sprintf( ' <span class="batchtempo-review">(%s)</span>', esc_html( /* translators: %s: number of order lines. */ sprintf( __( '%s to review', 'batchtempo' ), number_format_i18n( $totals['reviews'] ) ) ) ) : '';
			printf(
				'<li><a href="%1$s"%2$s>%3$s%4$s</a>%5$s</li>',
				esc_url(
					AdminController::url(
						array(
							'batch'   => $id,
							'section' => $key,
						)
					)
				),
				$key === $section ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				$count, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
				'history' === $key ? '' : ' | '
			);
		}
		echo '</ul><br class="clear">';
		match ( $section ) {
			'products' => $this->batch_products( $batch ),
			'orders'   => $this->batch_orders( $batch, $paged ),
			'history'  => $this->batch_history( $batch, $paged ),
		};
	}

	/**
	 * Lines of an order, to assign them or move them.
	 *
	 * @param int $id Order ID.
	 */
	public function order( int $id ): void {
		$order = current_user_can( 'edit_batchtempo_batches' ) && current_user_can( 'edit_shop_order', $id ) ? wc_get_order( $id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			$this->header( 'batches' );
			echo '<p>' . esc_html__( 'The order does not exist, or you cannot edit it.', 'batchtempo' ) . '</p>';
			return;
		}
		/* translators: %s: order number. */
		$this->header( 'batches', sprintf( __( 'Dates of order #%s', 'batchtempo' ), $order->get_order_number() ) );
		printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $order->get_edit_order_url() ), esc_html__( 'Back to the order', 'batchtempo' ) );
		$now   = $this->services->clock->request_now();
		$shown = 0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$commitment = Commitment::get( $item );
			$original   = Commitment::get( $item, Commitment::ORIGINAL_META );
			$targets    = $this->services->assignment->targets( $item, $now );
			$batch      = $commitment ? $this->services->batches->find_by_uuid( (string) $commitment['batch_uuid'] ) : null;
			if ( ! $commitment && ! $targets ) {
				continue;
			}
			++$shown;
			$field = 'batchtempo-target-' . $item->get_id();
			echo '<div class="batchtempo-panel"><h2>' . esc_html( $item->get_name() . ' × ' . Labels::qty( $item->get_quantity() ) ) . '</h2>';
			if ( $commitment ) {
				printf(
					'<p>%1$s: <strong>%2$s</strong>%3$s</p>',
					esc_html( DateText::label( $commitment['delivery_date'] ) ),
					esc_html( DateText::value( (string) $commitment['dispatch_date'], $commitment['delivery_date'] ) ),
					$batch ? ' · <a href="' . esc_url( AdminController::url( array( 'batch' => $batch->id ) ) ) . '">' . esc_html( $batch->reference() ) . '</a> ' . wp_kses_post( AdminController::status_badge( $batch->status ) ) : ''
				);
			} else {
				echo '<p>' . esc_html__( 'This line has no batch. Nothing changes until you confirm.', 'batchtempo' ) . '</p>';
			}
			if ( $original ) {
				/* translators: %s: date. */
				echo '<p class="description">' . esc_html( sprintf( __( 'Date first promised: %s', 'batchtempo' ), DateText::value( (string) $original['dispatch_date'], $original['delivery_date'] ) ) ) . '</p>';
			}
			if ( $batch ) {
				unset( $targets[ $batch->cycle_key ] );
			}
			if ( $batch && BatchStatus::Dispatched === $batch->status ) {
				echo '<p>' . esc_html__( 'The batch was dispatched, so this line can no longer be moved.', 'batchtempo' ) . '</p></div>';
				continue;
			}
			if ( ! $targets ) {
				echo '<p>' . esc_html__( 'There is no other batch available.', 'batchtempo' ) . '</p></div>';
				continue;
			}
			$this->form_start( 'reschedule', 'reschedule_' . $item->get_id() );
			printf( '<input type="hidden" name="order" value="%1$d"><input type="hidden" name="item" value="%2$d">', (int) $order->get_id(), (int) $item->get_id() );
			printf( '<p><label for="%1$s">%2$s</label><br><select name="cycle_key" id="%1$s">', esc_attr( $field ), esc_html__( 'New date', 'batchtempo' ) );
			foreach ( $targets as $key => $target ) {
				$text = DateText::label( $target['cycle']->delivery_date ) . ': ' . DateText::value( $target['cycle']->dispatch_date, $target['cycle']->delivery_date );
				if ( $target['batch'] ) {
					$text .= ' · ' . $target['batch']->reference() . ' (' . Labels::status( $target['batch']->status ) . ')';
				}
				printf( '<option value="%1$s">%2$s</option>', esc_attr( (string) $key ), esc_html( $text ) );
			}
			echo '</select></p>';
			$warning = __( 'The date in the order, the customer account and future emails will change.', 'batchtempo' );
			if ( ! has_action( 'batchtempo_reschedule_fields' ) ) {
				$warning .= ' ' . __( 'The customer is not notified, so tell them yourself.', 'batchtempo' );
			}
			if ( $batch && in_array( $batch->status, array( BatchStatus::InProduction, BatchStatus::Ready ), true ) ) {
				$warning .= ' ' . __( 'These units are already being produced in the current batch.', 'batchtempo' );
			}
			printf( '<p class="description">%1$s</p><p><label><input type="checkbox" name="confirm" value="1" required> %2$s</label></p>', esc_html( $warning ), esc_html__( 'I have checked the new date', 'batchtempo' ) );
			/**
			 * Fires inside the form that moves an order line.
			 *
			 * @since 1.1.0
			 *
			 * @param \WC_Order $order Order.
			 */
			do_action( 'batchtempo_reschedule_fields', $order );
			submit_button( $commitment ? __( 'Change date', 'batchtempo' ) : __( 'Assign to batch', 'batchtempo' ), 'primary', 'submit', true, array( 'id' => 'batchtempo-submit-' . $item->get_id() ) );
			echo '</form></div>';
		}
		if ( ! $shown ) {
			echo '<p>' . esc_html__( 'No line of this order can use batches. They may be virtual or excluded, or the calendar may be off.', 'batchtempo' ) . '</p>';
		}
	}

	/** Calendar form and preview. */
	public function calendar(): void {
		$flash    = $this->header( 'calendar' );
		$calendar = $this->services->calendars->base();
		$timezone = wp_timezone_string();
		$today    = $this->services->clock->request_now()->setTimezone( new \DateTimeZone( $timezone ) );
		$errors   = $flash['data']['fields'] ?? array();
		$values   = $flash['data']['values'] ?? ( $calendar ? $calendar->schedule->to_array() + array( 'enabled' => $calendar->enabled ? '1' : '' ) : array(
			'anchor_date'       => $today->modify( 'next wednesday' )->format( 'Y-m-d' ),
			'interval_weeks'    => 1,
			'cutoff_weekday'    => 3,
			'cutoff_time'       => '12:00',
			'production_offset' => 1,
			'dispatch_offset'   => 1,
			'delivery_offset'   => '',
			'min_lead_days'     => 0,
			'enabled'           => '1',
		) );

		if ( $calendar && $calendar->schedule->timezone !== $timezone ) {
			/* translators: 1: calendar timezone, 2: store timezone. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'This calendar still uses the %1$s timezone, but the store now uses %2$s. Save it to update the cutoffs.', 'batchtempo' ), $calendar->schedule->timezone, $timezone ) ) . '</p></div>';
		}
		echo '<div class="batchtempo-columns"><div class="batchtempo-panel">';
		$this->form_start( 'calendar', 'calendar' );
		echo '<table class="form-table" role="presentation">';
		$this->row( 'enabled', __( 'Status', 'batchtempo' ), $this->checkbox( 'enabled', ! empty( $values['enabled'] ), __( 'Assign new orders to batches', 'batchtempo' ) ), '', $errors );
		$this->row(
			'interval_weeks',
			__( 'Repeats', 'batchtempo' ),
			$this->select(
				'interval_weeks',
				$values['interval_weeks'],
				array(
					1 => __( 'Every week', 'batchtempo' ),
					2 => __( 'Every two weeks', 'batchtempo' ),
				),
				$errors
			),
			'',
			$errors
		);
		global $wp_locale;
		$days = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$days[ $day ] = $wp_locale->get_weekday( $day % 7 );
		}
		$this->row( 'cutoff_weekday', __( 'Cutoff day', 'batchtempo' ), $this->select( 'cutoff_weekday', $values['cutoff_weekday'], $days, $errors ), '', $errors );
		/* translators: %s: timezone. */
		$time_help = sprintf( __( 'Store timezone: %s. An order placed exactly at this time goes to the next batch.', 'batchtempo' ), $timezone );
		$this->row( 'cutoff_time', __( 'Cutoff time', 'batchtempo' ), $this->input( 'cutoff_time', 'time', $values['cutoff_time'], $errors ), $time_help, $errors );
		$this->row( 'anchor_date', __( 'First cutoff date', 'batchtempo' ), $this->input( 'anchor_date', 'date', $values['anchor_date'], $errors ), __( 'A real cutoff day. Batches repeat from here, so it decides which weeks are used when you work every two weeks.', 'batchtempo' ), $errors );
		$this->row( 'production_offset', __( 'Production', 'batchtempo' ), $this->input( 'production_offset', 'number', $values['production_offset'], $errors, 90 ), __( 'Days after the cutoff.', 'batchtempo' ), $errors );
		$this->row( 'dispatch_offset', __( 'Dispatch', 'batchtempo' ), $this->input( 'dispatch_offset', 'number', $values['dispatch_offset'], $errors, 90 ), __( 'Days after production.', 'batchtempo' ), $errors );
		$this->row( 'delivery_offset', __( 'Planned delivery (optional)', 'batchtempo' ), $this->input( 'delivery_offset', 'number', $values['delivery_offset'] ?? '', $errors, 90 ), __( 'Days after dispatch. Leave it empty if you do not control delivery: shoppers then see the dispatch date.', 'batchtempo' ), $errors );
		$this->row( 'min_lead_days', __( 'Minimum lead time', 'batchtempo' ), $this->input( 'min_lead_days', 'number', $values['min_lead_days'], $errors, 365 ), __( 'Minimum days between the order and its dispatch. With 14, an order goes to the first batch dispatched at least two weeks later. Use 0 for the next batch.', 'batchtempo' ), $errors );
		echo '</table>';
		if ( $calendar ) {
			echo '<p>' . esc_html__( 'Changes apply to new orders. Existing orders keep their dates.', 'batchtempo' ) . '</p>';
		}
		submit_button( __( 'Save calendar', 'batchtempo' ) );
		if ( AdminController::shows_pro() ) {
			printf( '<p class="description">%1$s <a href="%2$s">%3$s</a></p>', esc_html__( 'This calendar applies to the whole store.', 'batchtempo' ), esc_url( AdminController::url( array( 'tab' => 'pro' ) ) ), esc_html__( 'Calendars per product are part of Pro', 'batchtempo' ) );
		}
		echo '</form></div>';

		echo '<div class="batchtempo-panel"><h2>' . esc_html__( 'Next four batches', 'batchtempo' ) . '</h2>';
		if ( $errors ) {
			echo '<p>' . esc_html__( 'Correct the marked fields to see the dates.', 'batchtempo' ) . '</p>';
		} else {
			$values['timezone'] = $calendar ? $calendar->schedule->timezone : $timezone;
			if ( ! $calendar ) {
				echo '<p>' . esc_html__( 'Example with the values shown. Save the calendar to use it.', 'batchtempo' ) . '</p>';
			}
			$this->preview( Schedule::from_array( $values ) );
		}
		echo '</div></div>';
	}

	/** Settings form. */
	public function settings(): void {
		$this->header( 'settings' );
		$settings = Settings::all();
		echo '<div class="batchtempo-panel">';
		$this->form_start( 'settings', 'settings' );
		echo '<table class="form-table" role="presentation">';
		$this->row( 'show_on_product', __( 'Product page', 'batchtempo' ), $this->checkbox( 'show_on_product', $settings['show_on_product'], __( 'Show the next date above the add to cart button', 'batchtempo' ) ), __( 'You can also place it yourself with the "Next batch date" block or the [batchtempo_next_date] shortcode. The cart and checkout always show the date.', 'batchtempo' ) );
		$this->row( 'delivery_text', __( 'Delivery text', 'batchtempo' ), $this->input( 'delivery_text', 'text', $settings['delivery_text'] ), __( 'Used when the calendar has a planned delivery. It must include {date}. Leave it empty for the default text.', 'batchtempo' ) );
		$this->row( 'dispatch_text', __( 'Dispatch text', 'batchtempo' ), $this->input( 'dispatch_text', 'text', $settings['dispatch_text'] ), __( 'Used when the calendar has no planned delivery. It must include {date}.', 'batchtempo' ) );
		$this->row( 'event_retention_days', __( 'Keep history for', 'batchtempo' ), $this->input( 'event_retention_days', 'number', $settings['event_retention_days'], array(), 3650 ), __( 'Days, from 30 to 3650. Use 0 to keep it forever. Dates stored in orders are never deleted.', 'batchtempo' ) );
		$this->row( 'delete_data_on_uninstall', __( 'When deleting the plugin', 'batchtempo' ), $this->checkbox( 'delete_data_on_uninstall', $settings['delete_data_on_uninstall'], __( 'Also delete calendars, batches and history', 'batchtempo' ) ), __( 'This cannot be undone. Orders and their stored dates stay in WooCommerce.', 'batchtempo' ) );
		echo '</table>';
		submit_button( __( 'Save settings', 'batchtempo' ) );
		echo '</form></div>';
	}

	/**
	 * Title, tabs and result of the last form.
	 *
	 * @param string $current Current tab.
	 * @param string $title   Title, when it is not the main page.
	 * @return array{type:string,message:string,data:array<string,mixed>}|null
	 */
	public function header( string $current, string $title = '' ): ?array {
		echo '<h1><img class="batchtempo-mark" src="' . esc_url( plugins_url( 'assets/images/mark.svg', BATCHTEMPO_FILE ) ) . '" alt="" width="28" height="28">' . esc_html( '' !== $title ? $title : __( 'Production batches', 'batchtempo' ) ) . '</h1><hr class="wp-header-end">';
		$flash = AdminController::take_flash();
		if ( $flash ) {
			printf( '<div class="notice notice-%1$s is-dismissible" role="%2$s"><p>%3$s</p></div>', esc_attr( $flash['type'] ), 'error' === $flash['type'] ? 'alert' : 'status', esc_html( $flash['message'] ) );
		}
		$tabs = array(
			'home'    => __( 'Start', 'batchtempo' ),
			'batches' => __( 'Batches', 'batchtempo' ),
		);
		if ( current_user_can( 'manage_batchtempo' ) ) {
			$tabs['calendar'] = __( 'Calendar', 'batchtempo' );
			$tabs['settings'] = __( 'Settings', 'batchtempo' );
		}
		if ( AdminController::shows_pro() ) {
			$tabs['pro'] = 'BatchTempo Pro';
		}
		/**
		 * Filters the tabs.
		 *
		 * @since 1.1.0
		 *
		 * @param array<string,string> $tabs Labels by tab.
		 */
		$tabs = (array) apply_filters( 'batchtempo_admin_tabs', $tabs );
		echo '<nav class="nav-tab-wrapper" aria-label="BatchTempo">';
		foreach ( $tabs as $tab => $label ) {
			printf( '<a class="nav-tab%1$s" href="%2$s"%3$s>%4$s</a>', $tab === $current ? ' nav-tab-active' : '', esc_url( AdminController::url( 'home' === $tab ? array() : array( 'tab' => (string) $tab ) ) ), $tab === $current ? ' aria-current="page"' : '', esc_html( (string) $label ) );
		}
		echo '</nav>';
		return $flash;
	}

	/**
	 * Panel with the batch that is taking orders.
	 *
	 * @param Calendar $calendar Calendar.
	 */
	private function next_batch( Calendar $calendar ): void {
		$cycle = $this->services->planner->next( $calendar, $this->services->clock->request_now() );
		echo '<div class="batchtempo-panel"><h2>' . esc_html__( 'Next batch', 'batchtempo' ) . '</h2>';
		if ( ! $cycle ) {
			echo '<p>' . esc_html__( 'There is no batch available. Shoppers cannot buy products that use batches. Check the calendar and the cancelled batches.', 'batchtempo' ) . '</p></div>';
			return;
		}
		$batch = $this->services->batches->find_by_cycle( $calendar->id, $cycle->key() );
		$this->facts(
			$cycle,
			$calendar->schedule->timezone,
			$batch ? $this->services->batches->totals( $batch->id ) : array(
				'units'  => '0',
				'orders' => 0,
			)
		);
		/** This action is documented in src/Admin/Pages.php */
		do_action( 'batchtempo_batch_panel', $calendar->id, $cycle, $batch );
		if ( $batch ) {
			printf( '<p><a class="button button-primary" href="%1$s">%2$s</a></p>', esc_url( AdminController::url( array( 'batch' => $batch->id ) ) ), esc_html__( 'View batch', 'batchtempo' ) );
		} else {
			echo '<p>' . esc_html__( 'No orders yet. The batch is created with the first one.', 'batchtempo' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Dates and totals.
	 *
	 * @param \BatchTempo\Free\Domain\Cycle $cycle    Cycle.
	 * @param string                        $timezone Timezone.
	 * @param array<string,mixed>           $totals   Totals.
	 */
	public function facts( $cycle, string $timezone, array $totals ): void {
		$facts = array(
			__( 'Cutoff', 'batchtempo' )     => DateText::instant( $cycle->cutoff, $timezone ) . ' (' . $timezone . ')',
			__( 'Production', 'batchtempo' ) => DateText::date( $cycle->production_date ),
			__( 'Dispatch', 'batchtempo' )   => DateText::date( $cycle->dispatch_date ),
		);
		if ( $cycle->delivery_date ) {
			$facts[ __( 'Planned delivery', 'batchtempo' ) ] = DateText::date( $cycle->delivery_date );
		}
		$facts[ __( 'Orders', 'batchtempo' ) ] = number_format_i18n( $totals['orders'] );
		$facts[ __( 'Units', 'batchtempo' ) ]  = Labels::qty( $totals['units'] );
		echo '<dl class="batchtempo-facts">';
		foreach ( $facts as $label => $value ) {
			printf( '<div><dt>%1$s</dt><dd>%2$s</dd></div>', esc_html( (string) $label ), esc_html( $value ) );
		}
		echo '</dl>';
	}

	/**
	 * Status buttons. Each one opens its explanation and a confirmation, without scripts.
	 *
	 * @param Batch $batch Batch.
	 */
	private function transitions( Batch $batch ): void {
		$now = $this->services->clock->request_now();
		echo '<div class="batchtempo-actions">';
		foreach ( $batch->status->next() as $status ) {
			if ( BatchStatus::Open === $status && $now >= $batch->cycle->cutoff ) {
				continue;
			}
			list( $label, $effect ) = Labels::transition( $status );
			echo '<details><summary class="button">' . esc_html( $label ) . '</summary><div class="batchtempo-confirm"><p>' . esc_html( $effect ) . '</p>';
			$this->form_start( 'status', 'status_' . $batch->id );
			printf(
				'<input type="hidden" name="batch" value="%1$d"><input type="hidden" name="status" value="%2$s"><button type="submit" class="button %3$s">%4$s</button></form></div></details>',
				(int) $batch->id,
				esc_attr( $status->value ),
				BatchStatus::Cancelled === $status ? 'batchtempo-danger' : 'button-primary',
				/* translators: %s: action, such as "Close batch". */
				esc_html( sprintf( __( 'Confirm: %s', 'batchtempo' ), $label ) )
			);
		}
		echo '</div>';
	}

	/**
	 * Units per product.
	 *
	 * @param Batch $batch Batch.
	 */
	private function batch_products( Batch $batch ): void {
		$rows = array();
		foreach ( $this->services->assignments->products( $batch->id ) as $row ) {
			$product_id = (int) $row['variation_id'] ? (int) $row['variation_id'] : (int) $row['product_id'];
			$product    = wc_get_product( $product_id );
			$rows[]     = array(
				$product && $product->get_sku() ? $product->get_sku() : '—',
				/* translators: %d: product ID. */
				$product ? wp_strip_all_tags( $product->get_name() ) : sprintf( __( 'Deleted product #%d', 'batchtempo' ), $product_id ),
				Labels::qty( $row['confirmed'] ),
				Labels::qty( $row['pending'] ),
			);
		}
		$this->table(
			array( __( 'SKU', 'batchtempo' ), __( 'Product', 'batchtempo' ), __( 'Confirmed units', 'batchtempo' ), __( 'Units awaiting payment', 'batchtempo' ) ),
			array_map( static fn( array $row ): array => array_map( 'esc_html', $row ), $rows ),
			__( 'This batch has no units.', 'batchtempo' )
		);
	}

	/**
	 * Order lines.
	 *
	 * @param Batch $batch Batch.
	 * @param int   $paged Page.
	 */
	private function batch_orders( Batch $batch, int $paged ): void {
		$found = $this->services->assignments->for_batch( $batch->id, $paged, self::PER_PAGE );
		$rows  = array();
		foreach ( $found['items'] as $row ) {
			$order    = wc_get_order( (int) $row['order_id'] );
			$item     = $order instanceof \WC_Order ? $order->get_item( (int) $row['order_item_id'] ) : false;
			$can_edit = $order instanceof \WC_Order && current_user_can( 'edit_batchtempo_batches' ) && current_user_can( 'edit_shop_order', $order->get_id() );
			$action   = $can_edit && $item ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( AdminController::url( array( 'order' => $order->get_id() ) ) ), esc_html__( 'Change dates', 'batchtempo' ) ) : '';
			if ( '' !== $row['review_reason'] ) {
				$action = '<p class="batchtempo-review">' . esc_html( Labels::review( $row['review_reason'] ) ) . '</p>' . ( $can_edit ? $this->review_form( $row ) : '' ) . $action;
			}
			$rows[] = array(
				/* translators: %d: order ID. */
				$order instanceof \WC_Order ? sprintf( '<a href="%1$s">#%2$s</a>', esc_url( $order->get_edit_order_url() ), esc_html( $order->get_order_number() ) ) : esc_html( sprintf( __( 'Deleted order #%d', 'batchtempo' ), (int) $row['order_id'] ) ),
				$order instanceof \WC_Order ? esc_html( wc_get_order_status_name( $order->get_status() ) ) : '—',
				$item ? esc_html( $item->get_name() ) : '—',
				esc_html( Labels::qty( $row['qty'] ) ),
				esc_html( Labels::assignment( $row['status'] ) ),
				$action,
			);
		}
		$this->table( array( __( 'Order', 'batchtempo' ), __( 'Order status', 'batchtempo' ), __( 'Product', 'batchtempo' ), __( 'Units', 'batchtempo' ), __( 'In this batch', 'batchtempo' ), __( 'Actions', 'batchtempo' ) ), $rows, __( 'This batch has no orders.', 'batchtempo' ) );
		$this->pagination( $batch->id, 'orders', $paged, $found['total'], self::PER_PAGE );
	}

	/**
	 * Audit log.
	 *
	 * @param Batch $batch Batch.
	 * @param int   $paged Page.
	 */
	private function batch_history( Batch $batch, int $paged ): void {
		$found = $this->services->events->for_batch( $batch->id, $paged, 30 );
		$rows  = array();
		foreach ( $found['items'] as $row ) {
			$details = json_decode( $row['details'], true );
			$details = is_array( $details ) ? $details : array();
			$text    = Labels::event( $row['action'] );
			if ( 'status_changed' === $row['action'] ) {
				$from  = BatchStatus::tryFrom( (string) ( $details['from'] ?? '' ) );
				$to    = BatchStatus::tryFrom( (string) ( $details['to'] ?? '' ) );
				$text .= $from && $to ? ': ' . Labels::status( $from ) . ' → ' . Labels::status( $to ) : '';
			} elseif ( isset( $details['from_batch'], $details['to_batch'] ) ) {
				$text .= ': L-' . (int) $details['from_batch'] . ' → L-' . (int) $details['to_batch'];
			} elseif ( isset( $details['qty'] ) && is_array( $details['qty'] ) ) {
				$text .= ': ' . Labels::qty( (float) $details['qty'][0] ) . ' → ' . Labels::qty( (float) $details['qty'][1] );
			}
			$user   = (int) $row['actor_id'] ? get_userdata( (int) $row['actor_id'] ) : null;
			$rows[] = array(
				esc_html( DateText::instant( new \DateTimeImmutable( $row['created_at'], new \DateTimeZone( 'UTC' ) ), wp_timezone_string() ) ),
				esc_html( $text ),
				(int) $row['order_id'] ? esc_html( '#' . (int) $row['order_id'] ) : '—',
				/* translators: %d: user ID. */
				esc_html( (int) $row['actor_id'] ? ( $user ? $user->display_name : sprintf( __( 'Deleted user #%d', 'batchtempo' ), (int) $row['actor_id'] ) ) : __( 'Automatic', 'batchtempo' ) ),
			);
		}
		$this->table( array( __( 'Date', 'batchtempo' ), __( 'Change', 'batchtempo' ), __( 'Order', 'batchtempo' ), __( 'By', 'batchtempo' ) ), $rows, __( 'There are no changes yet.', 'batchtempo' ) );
		$this->pagination( $batch->id, 'history', $paged, $found['total'], 30 );
	}

	/**
	 * Buttons that settle a review. Escaped.
	 *
	 * @param array<string,string> $row Assignment.
	 */
	private function review_form( array $row ): string {
		ob_start();
		$this->form_start( 'review', 'review_' . (int) $row['order_item_id'] );
		printf(
			'<input type="hidden" name="order" value="%1$d"><input type="hidden" name="item" value="%2$d"><input type="hidden" name="batch" value="%3$d">',
			(int) $row['order_id'],
			(int) $row['order_item_id'],
			(int) $row['batch_id']
		);
		if ( in_array( $row['review_reason'], array( 'reduced_in_production', 'changed_in_production' ), true ) ) {
			printf( '<button class="button" name="decision" value="apply">%s</button> ', esc_html__( 'Update units', 'batchtempo' ) );
		}
		printf( '<button class="button" name="decision" value="keep">%s</button></form>', esc_html__( 'Leave as is', 'batchtempo' ) );
		return (string) ob_get_clean();
	}

	/**
	 * Table of the next four cycles.
	 *
	 * @param Schedule $schedule Schedule.
	 */
	private function preview( Schedule $schedule ): void {
		$rows = array();
		foreach ( $this->services->calculator->preview( $schedule, $this->services->clock->request_now() ) as $cycle ) {
			$rows[] = array_map(
				'esc_html',
				array(
					DateText::instant( $cycle->cutoff, $schedule->timezone ),
					DateText::date( $cycle->production_date ),
					DateText::date( $cycle->dispatch_date ),
					$cycle->delivery_date ? DateText::date( $cycle->delivery_date ) : '—',
				)
			);
		}
		$this->table( array( __( 'Cutoff', 'batchtempo' ), __( 'Production', 'batchtempo' ), __( 'Dispatch', 'batchtempo' ), __( 'Planned delivery', 'batchtempo' ) ), $rows, __( 'These values give no batch in the next two years.', 'batchtempo' ) );
		/* translators: %s: timezone. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Timezone: %s', 'batchtempo' ), $schedule->timezone ) ) . '</p>';
	}

	/**
	 * Simple table.
	 *
	 * @param string[]   $head    Headings.
	 * @param string[][] $rows    Rows of escaped HTML.
	 * @param string     $no_rows Text without rows.
	 */
	public function table( array $head, array $rows, string $no_rows ): void {
		if ( ! $rows ) {
			echo '<p>' . esc_html( $no_rows ) . '</p>';
			return;
		}
		echo '<div class="batchtempo-scroll" tabindex="0"><table class="widefat striped"><thead><tr>';
		foreach ( $head as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . implode( '</td><td>', $row ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cells are escaped by the caller.
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Page links.
	 *
	 * @param int    $batch_id Batch ID.
	 * @param string $section  Section.
	 * @param int    $paged    Page.
	 * @param int    $total    Rows.
	 * @param int    $per_page Page size.
	 */
	private function pagination( int $batch_id, string $section, int $paged, int $total, int $per_page ): void {
		$links = paginate_links(
			array(
				'base'    => add_query_arg(
					'paged',
					'%#%',
					AdminController::url(
						array(
							'batch'   => $batch_id,
							'section' => $section,
						)
					)
				),
				'format'  => '',
				'current' => $paged,
				'total'   => (int) ceil( $total / $per_page ),
			)
		);
		if ( $links ) {
			echo '<nav class="batchtempo-pages" aria-label="' . esc_attr__( 'Pages', 'batchtempo' ) . '">' . wp_kses_post( $links ) . '</nav>';
		}
	}

	/**
	 * Opens a form that posts to AdminController.
	 *
	 * @param string $action Form.
	 * @param string $nonce  Nonce name.
	 */
	public function form_start( string $action, string $nonce ): void {
		printf( '<form method="post" action="%1$s"><input type="hidden" name="action" value="batchtempo_%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $action ) );
		// Several forms share a page, so the field has no ID.
		printf( '<input type="hidden" name="_wpnonce" value="%s">', esc_attr( wp_create_nonce( 'batchtempo_' . $nonce ) ) );
	}

	/**
	 * Row of a settings table.
	 *
	 * @param string               $name   Field.
	 * @param string               $label  Label.
	 * @param string               $field  Escaped control.
	 * @param string               $help   Help.
	 * @param array<string,string> $errors Errors by field.
	 */
	public function row( string $name, string $label, string $field, string $help = '', array $errors = array() ): void {
		$is_check = str_contains( $field, 'type="checkbox"' );
		echo '<tr><th scope="row">' . ( $is_check ? esc_html( $label ) : '<label for="batchtempo-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>' ) . '</th><td>';
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by input(), select() and checkbox().
		if ( isset( $errors[ $name ] ) ) {
			printf( '<p class="batchtempo-error" id="batchtempo-%1$s-error">%2$s</p>', esc_attr( $name ), esc_html( $errors[ $name ] ) );
		}
		if ( '' !== $help ) {
			printf( '<p class="description" id="batchtempo-%1$s-help">%2$s</p>', esc_attr( $name ), esc_html( $help ) );
		}
		echo '</td></tr>';
	}

	/**
	 * Input. Escaped.
	 *
	 * @param string               $name   Field.
	 * @param string               $type   Type.
	 * @param mixed                $value  Value.
	 * @param array<string,string> $errors Errors by field.
	 * @param int                  $max    Maximum of a number.
	 */
	public function input( string $name, string $type, mixed $value, array $errors = array(), int $max = 0 ): string {
		return sprintf(
			'<input type="%1$s" name="%2$s" id="batchtempo-%2$s" value="%3$s" class="%4$s"%5$s%6$s>',
			esc_attr( $type ),
			esc_attr( $name ),
			esc_attr( (string) $value ),
			'text' === $type ? 'regular-text' : ( 'number' === $type ? 'small-text' : '' ),
			$max ? ' min="0" max="' . $max . '" step="1"' : '',
			$this->described( $name, $errors )
		);
	}

	/**
	 * Select. Escaped.
	 *
	 * @param string                   $name    Field.
	 * @param mixed                    $value   Selected value.
	 * @param array<int|string,string> $options Options.
	 * @param array<string,string>     $errors  Errors by field.
	 */
	public function select( string $name, mixed $value, array $options, array $errors = array() ): string {
		$html = '';
		foreach ( $options as $key => $label ) {
			$html .= sprintf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $key ), selected( (string) $value, (string) $key, false ), esc_html( $label ) );
		}
		return sprintf( '<select name="%1$s" id="batchtempo-%1$s"%2$s>%3$s</select>', esc_attr( $name ), $this->described( $name, $errors ), $html );
	}

	/**
	 * Checkbox. Escaped.
	 *
	 * @param string $name    Field.
	 * @param bool   $checked Whether it is ticked.
	 * @param string $label   Label.
	 */
	public function checkbox( string $name, bool $checked, string $label ): string {
		return sprintf( '<label><input type="checkbox" name="%1$s" id="batchtempo-%1$s" value="1"%2$s> %3$s</label>', esc_attr( $name ), checked( $checked, true, false ), esc_html( $label ) );
	}

	/**
	 * Links a control to its error.
	 *
	 * @param string               $name   Field.
	 * @param array<string,string> $errors Errors by field.
	 */
	private function described( string $name, array $errors ): string {
		return isset( $errors[ $name ] ) ? sprintf( ' aria-invalid="true" aria-describedby="batchtempo-%s-error"', esc_attr( $name ) ) : '';
	}
}
