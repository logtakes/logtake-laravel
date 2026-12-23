<?php

namespace Logtakes\Laravel;

// Integration::reporter() stops this exception from being reported or logged.
// It does not implement Laravel's ShouldntReport because Laravel 10 has no such interface.
final class DeliveryFailure extends \RuntimeException {}
