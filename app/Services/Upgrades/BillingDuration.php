<?php

namespace App\Services\Upgrades;

use App\Services\Logic\BillingCycleTiming;

final class BillingDuration
{
	public function cycleToTime($billingcycle, $number = 1, $start = 0, $ontrial = "day", $other = false)
	{
		if (in_array($billingcycle, ["hour", "day", "ontrial"], true)) {
			$timing = BillingCycleTiming::shortCycle($billingcycle, $number, $ontrial);
			if ($timing === null) {
				return 0;
			}
			$secondsPerUnit = $timing["unit"] === "day" ? 86400 : 3600;
			$duration = $secondsPerUnit * $timing["number"];
			return is_finite((float) $duration) ? $duration : 0;
		}

		if ($other) {
			switch ($billingcycle) {
				case "monthly":
					$cycletime = 2592000;
					break;
				case "quarterly":
					$cycletime = 7776000;
					break;
				case "semiannually":
					$cycletime = 15552000;
					break;
				case "annually":
					$cycletime = 31104000;
					break;
				case "biennially":
					$cycletime = 62208000;
					break;
				case "triennially":
					$cycletime = 93312000;
					break;
				case "fourly":
					$cycletime = 124416000;
					break;
				case "fively":
					$cycletime = 155520000;
					break;
				case "sixly":
					$cycletime = 186624000;
					break;
				case "sevenly":
					$cycletime = 217728000;
					break;
				case "eightly":
					$cycletime = 248832000;
					break;
				case "ninely":
					$cycletime = 279936000;
					break;
				case "tenly":
					$cycletime = 311040000;
					break;
				default:
					$cycletime = 0;
					break;
			}
			return $cycletime;
		}
		switch ($billingcycle) {
			case "monthly":
				$cycletime = strtotime("1 month", $start) - $start;
				break;
			case "quarterly":
				$cycletime = strtotime("3 month", $start) - $start;
				break;
			case "semiannually":
				$cycletime = strtotime("6 month", $start) - $start;
				break;
			case "annually":
				$cycletime = strtotime("1 year", $start) - $start;
				break;
			case "biennially":
				$cycletime = strtotime("2 year", $start) - $start;
				break;
			case "triennially":
				$cycletime = strtotime("3 year", $start) - $start;
				break;
			case "fourly":
				$cycletime = strtotime("4 year", $start) - $start;
				break;
			case "fively":
				$cycletime = strtotime("5 year", $start) - $start;
				break;
			case "sixly":
				$cycletime = strtotime("6 year", $start) - $start;
				break;
			case "sevenly":
				$cycletime = strtotime("7 year", $start) - $start;
				break;
			case "eightly":
				$cycletime = strtotime("8 year", $start) - $start;
				break;
			case "ninely":
				$cycletime = strtotime("9 year", $start) - $start;
				break;
			case "tenly":
				$cycletime = strtotime("10 year", $start) - $start;
				break;
			default:
				$cycletime = 0;
				break;
		}
		return $cycletime;
	}
}
