<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ConfigurationTest extends TestCase
{
    public function test_les_dates_sont_stockees_en_utc(): void
    {
        $config = require __DIR__.'/../../config/app.php';

        $this->assertSame('UTC', $config['timezone']);
    }
}
