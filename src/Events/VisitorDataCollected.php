<?php

namespace FNP\ElVisitor\Events;

use FNP\ElVisitor\Models\Visitor;

/**
 * Fired by the endpoint after storing the browser data. The visitor already includes that data.
 */
class VisitorDataCollected
{
    /**
     * @param  string  $version  Version of the script that sent the data, "basic" or "full"
     */
    public function __construct(
        public Visitor $visitor,
        public string $version,
    ) {}
}
