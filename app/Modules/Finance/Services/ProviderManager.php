<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Contracts\PaymentProvider;
use App\Modules\Finance\Providers\ConnectIpsProvider;
use App\Modules\Finance\Providers\EsewaProvider;
use App\Modules\Finance\Providers\FonepayProvider;
use App\Modules\Finance\Providers\KhaltiProvider;
use App\Modules\Finance\Providers\ManualBankProvider;
use App\Modules\Finance\Providers\StripeProvider;
use InvalidArgumentException;

class ProviderManager
{
    private const MAP = [
        'esewa' => EsewaProvider::class,
        'khalti' => KhaltiProvider::class,
        'fonepay' => FonepayProvider::class,
        'connectips' => ConnectIpsProvider::class,
        'manual' => ManualBankProvider::class,
        'stripe' => StripeProvider::class,
    ];

    public function __construct(private readonly ProviderConfig $config) {}

    public function provider(string $key): PaymentProvider
    {
        $class = self::MAP[$key] ?? throw new InvalidArgumentException("Unknown payment provider: {$key}");

        return new $class($this->config);
    }

    /** @return list<array{key:string, configured:bool, environment:string}> */
    public function catalog(): array
    {
        return collect(array_keys(self::MAP))->map(fn ($key) => [
            'key' => $key,
            'configured' => $this->provider($key)->configured(),
            'environment' => $this->config->environment($key),
        ])->all();
    }

    /** @return list<string> */
    public function configuredKeys(): array
    {
        return collect($this->catalog())->where('configured', true)->pluck('key')->all();
    }
}
