<?php

final class RateLimiter
{
    public static function hit(string $scope, string $identifier, int $maxAttempts = 5, int $windowSeconds = 300): bool
    {
        if (!Database::isInstalled()) {
            return true;
        }
        return Database::immediateTransaction(function (PDO $pdo) use ($scope, $identifier, $maxAttempts, $windowSeconds): bool {
            $now = time();
            $stmt = $pdo->prepare('SELECT window_start, attempts FROM rate_limits WHERE scope = ? AND identifier = ?');
            $stmt->execute([$scope, $identifier]);
            $row = $stmt->fetch();
            if (!$row || (int) $row['window_start'] + $windowSeconds < $now) {
                $pdo->prepare('INSERT INTO rate_limits (scope, identifier, window_start, attempts) VALUES (?, ?, ?, 1) ON CONFLICT(scope, identifier) DO UPDATE SET window_start=excluded.window_start, attempts=1')->execute([$scope, $identifier, $now]);
                return true;
            }
            $attempts = (int) $row['attempts'] + 1;
            $pdo->prepare('UPDATE rate_limits SET attempts = ? WHERE scope = ? AND identifier = ?')->execute([$attempts, $scope, $identifier]);
            return $attempts <= $maxAttempts;
        });
    }
}
