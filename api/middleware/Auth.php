<?php

class Auth
{
    public const ROLE_DEVICE = 'device';
    public const ROLE_READ   = 'read';
    public const ROLE_ADMIN  = 'admin';

    private string $role;
    private ?int   $stationId;

    private function __construct(string $role, ?int $stationId = null)
    {
        $this->role      = $role;
        $this->stationId = $stationId;
    }

    public function getRole(): string  { return $this->role; }
    public function getStationId(): ?int { return $this->stationId; }

    public function requireRole(string ...$roles): void
    {
        if (!in_array($this->role, $roles, true)) {
            Response::forbidden();
        }
    }

    /**
     * Liest den X-API-Key Header und bestimmt die Rolle.
     * Bricht mit 401 ab wenn kein Key vorhanden, mit 403 wenn ungültig.
     */
    public static function resolve(): self
    {
        $key = $_SERVER['HTTP_X_API_KEY'] ?? null;

        if (empty($key)) {
            Response::unauthorized();
        }

        $db = Database::connect();

        // 1. Device-Key? → stations.api_key
        $stmt = $db->prepare(
            'SELECT id FROM stations WHERE api_key = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$key]);
        $station = $stmt->fetch();

        if ($station) {
            return new self(self::ROLE_DEVICE, (int)$station['id']);
        }

        // 2. Read/Admin-Key? → api_keys
        $stmt = $db->prepare(
            'SELECT role FROM api_keys WHERE api_key = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$key]);
        $apiKey = $stmt->fetch();

        if ($apiKey) {
            return new self($apiKey['role']);
        }

        Response::unauthorized();
    }
}
