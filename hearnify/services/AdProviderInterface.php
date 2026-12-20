<?php
declare(strict_types=1);

interface AdProviderInterface
{
    public function isEnabled(): bool;
    public function placementConfig(string $placement): array;
    public function verifyCallback(array $payload): bool;
}

final class DisabledAdProvider implements AdProviderInterface
{
    public function isEnabled(): bool { return false; }
    public function placementConfig(string $placement): array { return ['enabled'=>false,'placement'=>$placement]; }
    public function verifyCallback(array $payload): bool { return false; }
}
