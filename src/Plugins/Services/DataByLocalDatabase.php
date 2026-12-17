<?php

namespace FNP\ElVisitor\Plugins\Services;

use FNP\ElVisitor\Interfaces\VisitorPlugin;
use FNP\ElVisitor\Models\Visitor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use MaxMind\Db\Reader;
use Throwable;

class DataByLocalDatabase implements VisitorPlugin
{
    public function apply(Visitor $visitor): void
    {
        if ( ! filter_var($visitor->ip, FILTER_VALIDATE_IP)) {
            return;
        }

        foreach (config('visitor.databases', []) as $file => $database) {
            $ipVersion = $database['ip_version'] ?? null;

            if ($ipVersion && $ipVersion != $visitor->ipVersion) {
                continue;
            }

            try {
                $this->applyDatabase($visitor, $file, $database['fields'] ?? []);
            } catch (Throwable $e) {
                Log::warning('Problem reading the local IP database ' . $file, [$e->getMessage()]);
            }
        }

        if ($visitor->providerId) {
            $visitor->organisation = 'AS' . $visitor->providerId . ' ' . $visitor->providerName;
        }
    }

    protected function applyDatabase(Visitor $visitor, string $file, array $fields): void
    {
        $path = config('visitor.database_path') . '/' . $file;

        if ( ! file_exists($path)) {
            return;
        }

        $reader = new Reader($path);

        try {
            $record = $reader->get($visitor->ip);
        } finally {
            $reader->close();
        }

        if ( ! is_array($record)) {
            return;
        }

        foreach ($fields as $property => $source) {
            $value = $this->value($record, $source);

            // Databases use empty strings for unknown values; keep what is already known
            if ( ! is_null($value) && $value !== '') {
                $this->set($visitor, $property, $value);
            }
        }
    }

    protected function value(array $record, array|string $source): mixed
    {
        if (is_string($source)) {
            return Arr::get($record, $source);
        }

        $values = array_map(fn (string $path) => Arr::get($record, $path), $source);

        return in_array(null, $values, true) || in_array('', $values, true)
            ? null
            : implode(',', $values);
    }

    protected function set(Visitor $visitor, string $property, mixed $value): void
    {
        if (str_starts_with($property, 'extra.')) {
            Arr::set($visitor->extra, substr($property, 6), $value);

            return;
        }

        if ( ! property_exists($visitor, $property)) {
            throw new InvalidArgumentException("Unknown visitor property \"{$property}\" in the field mapping");
        }

        $visitor->{$property} = $value;
    }
}
