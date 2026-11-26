<?php

namespace App\Modules\Payments\Providers;

class PaymentProviderRegistry
{
    /** @var array<string, PaymentProvider> */
    private array $providers = [];

    public function __construct(ClickProvider $click, PaymeProvider $payme)
    {
        foreach ([$click, $payme] as $provider) {
            $this->providers[$provider->key()] = $provider;
        }
    }

    public function find(string $key): ?PaymentProvider
    {
        $provider = $this->providers[$key] ?? null;

        return $provider?->isEnabled() ? $provider : null;
    }

    /**
     * Frontendga ko'rsatiladigan to'lov usullari. "manual" (chek orqali) doim mavjud.
     *
     * @return list<array{key: string, label: string}>
     */
    public function availableMethods(): array
    {
        $methods = [['key' => 'manual', 'label' => 'Karta yoki kassa orqali (chek yuklash)']];

        foreach ($this->providers as $provider) {
            if ($provider->isEnabled()) {
                $methods[] = ['key' => $provider->key(), 'label' => $provider->label()];
            }
        }

        return $methods;
    }
}
