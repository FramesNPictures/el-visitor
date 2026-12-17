<?php

namespace FNP\ElVisitor\Services;

use DateTimeZone;
use IntlTimeZone;

class TimezoneMatcher
{
    /**
     * Whether the timezone is not used in the given country; null when that cannot be told.
     */
    public function differs(?string $timezone, ?string $country): ?bool
    {
        $country = strtoupper((string) $country);

        if ( ! $timezone || ! preg_match('/^[A-Z]{2}$/', $country)) {
            return null;
        }

        $countryTimezones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country);

        if ( ! $countryTimezones) {
            return null;
        }

        if (in_array($timezone, $countryTimezones, true)) {
            return false;
        }

        // Browsers may report legacy names, e.g. Asia/Calcutta, which PHP does not list
        if (class_exists(IntlTimeZone::class)) {
            return ! in_array(
                $this->canonical($timezone),
                array_map(fn (string $name) => $this->canonical($name), $countryTimezones),
                true,
            );
        }

        // Without the intl extension a legacy name cannot be attributed to a country
        return in_array($timezone, DateTimeZone::listIdentifiers(), true) ? true : null;
    }

    protected function canonical(string $timezone): string
    {
        return IntlTimeZone::getCanonicalID($timezone) ?: $timezone;
    }
}
