<?php

require_once __DIR__ . '/db.php';

try {
    $db = getDatabase();

    $db->beginTransaction();

    $db->exec(
        "UPDATE visits
         SET visit_count = visit_count + 1
         WHERE id = 1"
    );

    $visits = $db->query(
        "SELECT visit_count FROM visits WHERE id = 1"
    )->fetchColumn();

    $db->commit();

    $hostname = gethostname() ?: 'unknown';

} catch (Throwable $e) {
    http_response_code(503);
    exit('Database unavailable');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>DevOps Take-Home Task</title>
</head>
<body>
    <h1>DevOps Take-Home Task</h1>
    <?php if (getenv('APP_MESSAGE')): ?>
    <p><?= htmlspecialchars(getenv('APP_MESSAGE')) ?></p>
    <?php endif; ?>

    <p>Container hostname:
        <?= htmlspecialchars($hostname) ?>
    </p>

    <p>Total visits:
        <?= htmlspecialchars((string) $visits) ?>
    </p>
</body>
</html>
