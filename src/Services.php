<?php
/**
 * Service container.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free;

use BatchTempo\Free\Application\BatchAssignmentService;
use BatchTempo\Free\Application\BatchPlanner;
use BatchTempo\Free\Application\BatchTransitionService;
use BatchTempo\Free\Application\CalendarService;
use BatchTempo\Free\Application\EligibilityResolver;
use BatchTempo\Free\Domain\ScheduleCalculator;
use BatchTempo\Free\Infrastructure\AssignmentRepository;
use BatchTempo\Free\Infrastructure\BatchRepository;
use BatchTempo\Free\Infrastructure\CalendarRepository;
use BatchTempo\Free\Infrastructure\Clock;
use BatchTempo\Free\Infrastructure\EventLog;
use BatchTempo\Free\Infrastructure\Maintenance;
use BatchTempo\Free\Infrastructure\OrderLifecycleSubscriber;

/**
 * Creates every service once.
 */
final class Services {

	/**
	 * Clock.
	 *
	 * @var Clock
	 */
	public readonly Clock $clock;

	/**
	 * Calculator.
	 *
	 * @var ScheduleCalculator
	 */
	public readonly ScheduleCalculator $calculator;

	/**
	 * Calendars.
	 *
	 * @var CalendarRepository
	 */
	public readonly CalendarRepository $calendars;

	/**
	 * Batches.
	 *
	 * @var BatchRepository
	 */
	public readonly BatchRepository $batches;

	/**
	 * Assignments.
	 *
	 * @var AssignmentRepository
	 */
	public readonly AssignmentRepository $assignments;

	/**
	 * Audit log.
	 *
	 * @var EventLog
	 */
	public readonly EventLog $events;

	/**
	 * Eligibility.
	 *
	 * @var EligibilityResolver
	 */
	public readonly EligibilityResolver $eligibility;

	/**
	 * Planner.
	 *
	 * @var BatchPlanner
	 */
	public readonly BatchPlanner $planner;

	/**
	 * Assignment service.
	 *
	 * @var BatchAssignmentService
	 */
	public readonly BatchAssignmentService $assignment;

	/**
	 * Transition service.
	 *
	 * @var BatchTransitionService
	 */
	public readonly BatchTransitionService $transitions;

	/**
	 * Calendar changes.
	 *
	 * @var CalendarService
	 */
	public readonly CalendarService $calendar_service;

	/**
	 * Order events.
	 *
	 * @var OrderLifecycleSubscriber
	 */
	public readonly OrderLifecycleSubscriber $lifecycle;

	/**
	 * Scheduled job.
	 *
	 * @var Maintenance
	 */
	public readonly Maintenance $maintenance;

	/** Builds the object graph. */
	public function __construct() {
		$this->clock            = new Clock();
		$this->calculator       = new ScheduleCalculator();
		$this->calendars        = new CalendarRepository();
		$this->batches          = new BatchRepository();
		$this->assignments      = new AssignmentRepository();
		$this->events           = new EventLog();
		$this->eligibility      = new EligibilityResolver( $this->calendars );
		$this->planner          = new BatchPlanner( $this->calculator, $this->batches );
		$this->assignment       = new BatchAssignmentService( $this->eligibility, $this->planner, $this->calendars, $this->batches, $this->assignments, $this->events );
		$this->transitions      = new BatchTransitionService( $this->batches, $this->assignments, $this->planner, $this->events );
		$this->calendar_service = new CalendarService( $this->calendars, $this->planner, $this->events );
		$this->lifecycle        = new OrderLifecycleSubscriber( $this->assignment, $this->events, $this->clock );
		$this->maintenance      = new Maintenance( $this->calendars, $this->batches, $this->planner, $this->transitions, $this->assignment, $this->events, $this->clock );
	}
}
