<?php

namespace Registry;

/**
 * Append-only trail of who changed what. Clinical registries need this for
 * governance; nothing in the app ever updates or deletes these rows.
 */
final class Audit
{
    /**
     * @param array<int, array{field: string, from: mixed, to: mixed}>|null $changes
     *        Field-level before/after values for the change being recorded.
     */
    public static function record(string $action, string $entity, ?int $entityId = null, ?string $details = null, ?array $changes = null): void
    {
        $user = Auth::user();

        Database::insert('audit_log', [
            'user_id'    => $user['id'] ?? null,
            'username'   => $user['username'] ?? null,
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId,
            'details'    => $details,
            'changes'    => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function recent(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));

        return Database::all("SELECT * FROM audit_log ORDER BY id DESC LIMIT {$limit}");
    }
}
