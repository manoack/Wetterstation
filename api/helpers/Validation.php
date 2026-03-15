<?php

class Validation
{
    /**
     * Prüft ob alle Pflichtfelder im Array vorhanden und nicht leer sind.
     * Gibt eine Liste fehlender Felder zurück (leer = alles ok).
     */
    public static function requireFields(array $data, array $fields): array
    {
        $missing = [];
        foreach ($fields as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    /**
     * Validiert einen ISO-8601-Datetime-String und gibt ein DateTime-Objekt zurück.
     * Gibt null zurück wenn das Format ungültig ist.
     */
    public static function parseDateTime(string $value): ?DateTimeImmutable
    {
        $dt = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value)
           ?: DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $value)
           ?: DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);

        return $dt ?: null;
    }

    /**
     * Gibt den Body des Requests als assoziatives Array zurück.
     * Bricht mit 400 ab wenn der Body kein valides JSON ist.
     */
    public static function jsonBody(): array
    {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!is_array($data)) {
            Response::error('INVALID_JSON', 'Request body must be valid JSON.', 400);
        }

        return $data;
    }

    public static function isPositiveInt(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false && (int)$value > 0;
    }
}
