<?php

namespace App\Services\Couriers;

use App\Models\Courier;
use InvalidArgumentException;

class CourierRegistry
{
    private const DRIVERS = [
        'steadfast' => SteadfastDriver::class,
        'pathao' => PathaoDriver::class,
        'carrybee' => CarrybeeDriver::class,
    ];

    public function for(Courier $courier): CourierDriver
    {
        $class = self::DRIVERS[$courier->driver] ?? throw new InvalidArgumentException("Unknown courier driver [{$courier->driver}].");

        return app($class)->forCourier($courier);
    }

    public function forCode(string $code): CourierDriver
    {
        return $this->for(Courier::where('code', $code)->firstOrFail());
    }
}
