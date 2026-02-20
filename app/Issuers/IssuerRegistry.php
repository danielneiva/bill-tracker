<?php

namespace App\Issuers;

class IssuerRegistry
{
    /** @var array<string, IssuerContract> */
    private array $issuers = [];

    public function register(IssuerContract $issuer): void
    {
        $this->issuers[$issuer->slug()] = $issuer;
    }

    public function get(string $slug): ?IssuerContract
    {
        return $this->issuers[$slug] ?? null;
    }

    /**
     * @return array<string, IssuerContract>
     */
    public function all(): array
    {
        return $this->issuers;
    }

    /**
     * @return string[]
     */
    public function slugs(): array
    {
        return array_keys($this->issuers);
    }
}