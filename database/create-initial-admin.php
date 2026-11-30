<?php

if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

if (getenv("BMKG_ALLOW_INITIAL_ADMIN_SETUP") !== "1") {
    fwrite(STDERR, "Set BMKG_ALLOW_INITIAL_ADMIN_SETUP=1 to explicitly enable this one-time setup.\n");
    exit(1);
}

require_once __DIR__ . "/../config/koneksi.php";

$username = trim((string) getenv("BMKG_INITIAL_ADMIN_USERNAME"));
$password = (string) getenv("BMKG_INITIAL_ADMIN_PASSWORD");
$name = trim((string) getenv("BMKG_INITIAL_ADMIN_NAME"));

if (
    !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)
    || strlen($password) < 16
    || $name === ""
    || strlen($name) > 100
) {
    fwrite(STDERR, "Provide a valid username and name, and a password of at least 16 characters through environment variables.\n");
    exit(1);
}

$databaseResult = $koneksi->query("SELECT DATABASE() AS database_name");
$databaseRow = $databaseResult->fetch_assoc();
$databaseName = (string) ($databaseRow["database_name"] ?? "");
$databaseResult->free();
$expectedDatabase = getenv("BMKG_INITIAL_ADMIN_DATABASE");
if (
    $expectedDatabase === false
    || $expectedDatabase === ""
    || !hash_equals($expectedDatabase, $databaseName)
) {
    fwrite(STDERR, "The selected database does not match BMKG_INITIAL_ADMIN_DATABASE.\n");
    exit(1);
}

$lockName = "initial-admin-" . substr(hash("sha256", $databaseName), 0, 48);

$lockStmt = $koneksi->prepare("SELECT GET_LOCK(?, 5) AS acquired");
$lockStmt->bind_param("s", $lockName);
$lockStmt->execute();
$lockResult = $lockStmt->get_result();
$lockRow = $lockResult->fetch_assoc();
$lockResult->free();
$lockStmt->close();

if ((int) ($lockRow["acquired"] ?? 0) !== 1) {
    fwrite(STDERR, "Could not acquire the initial-admin setup lock.\n");
    exit(1);
}

try {
    $koneksi->begin_transaction();
    $usersResult = $koneksi->query("SELECT COUNT(*) AS total FROM users FOR UPDATE");
    $usersRow = $usersResult->fetch_assoc();
    $usersResult->free();

    if ((int) ($usersRow["total"] ?? 0) !== 0) {
        throw new RuntimeException("The users table is not empty.");
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $role = "admin";
    $insertStmt = $koneksi->prepare(
        "INSERT INTO users (username, password, nama, role) VALUES (?, ?, ?, ?)"
    );
    $insertStmt->bind_param("ssss", $username, $passwordHash, $name, $role);
    $insertStmt->execute();
    $insertStmt->close();
    $koneksi->commit();
    fwrite(STDOUT, "Initial administrator created.\n");
} catch (Throwable $e) {
    $koneksi->rollback();
    error_log(
        "Initial administrator setup failed: "
        . get_class($e)
        . " in "
        . basename($e->getFile())
        . ":"
        . $e->getLine()
    );
    fwrite(STDERR, "Initial administrator was not created. Check the local PHP error log.\n");
    exit(1);
} finally {
    $releaseStmt = $koneksi->prepare("SELECT RELEASE_LOCK(?)");
    $releaseStmt->bind_param("s", $lockName);
    $releaseStmt->execute();
    $releaseStmt->close();
}
