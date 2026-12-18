<?php

final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $statement = $this->pdo->prepare(
            'SELECT payload FROM public.app_sessions WHERE session_id = :session_id'
        );
        $statement->execute([':session_id' => $id]);
        $payload = $statement->fetchColumn();

        return $payload === false ? '' : (string) $payload;
    }

    public function write(string $id, string $data): bool
    {
        return $this->store($id, $data);
    }

    public function destroy(string $id): bool
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM public.app_sessions WHERE session_id = :session_id'
        );

        return $statement->execute([':session_id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM public.app_sessions WHERE last_activity < :cutoff'
        );
        $statement->execute([':cutoff' => time() - $max_lifetime]);

        return $statement->rowCount();
    }

    public function validateId(string $id): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM public.app_sessions WHERE session_id = :session_id LIMIT 1'
        );
        $statement->execute([':session_id' => $id]);

        return $statement->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->store($id, $data);
    }

    private function store(string $id, string $data): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO public.app_sessions (session_id, payload, last_activity)
             VALUES (:session_id, :payload, :last_activity)
             ON CONFLICT (session_id) DO UPDATE
             SET payload = EXCLUDED.payload,
                 last_activity = EXCLUDED.last_activity'
        );

        return $statement->execute([
            ':session_id' => $id,
            ':payload'    => $data,
            ':last_activity' => time(),
        ]);
    }
}
