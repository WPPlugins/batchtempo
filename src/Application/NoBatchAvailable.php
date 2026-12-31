<?php
/**
 * Exception.
 *
 * @package BatchTempo
 */

namespace BatchTempo\Free\Application;

/**
 * An eligible product has no batch within the search horizon.
 */
final class NoBatchAvailable extends \RuntimeException {}
