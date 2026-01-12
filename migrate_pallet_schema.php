<?php
require_once 'config/db.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Starting Database Migration for Pallet Management...\n";

    // 1. Create warehouse_locations table
    $sqlLocations = "CREATE TABLE IF NOT EXISTS warehouse_locations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        location_code VARCHAR(50) NOT NULL UNIQUE, -- Format: W1-A1-1
        capacity INT DEFAULT 2, -- Max 2 pallets
        current_usage INT DEFAULT 0,
        section VARCHAR(50), 
        status ENUM('Available', 'Partially Occupied', 'Full', 'Maintenance') DEFAULT 'Available',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $pdo->exec($sqlLocations);
    echo "[SUCCESS] Table 'warehouse_locations' created or already exists.\n";

    // 2. Add sample locations if empty
    $stmt = $pdo->query("SELECT COUNT(*) FROM warehouse_locations");
    if ($stmt->fetchColumn() == 0) {
        $sampleLocations = [
            'W1-A1-1',
            'W1-A1-2',
            'W1-A1-3',
            'W1-A2-1',
            'W1-A2-2',
            'W1-A2-3',
            'W2-B1-1',
            'W2-B1-2'
        ];
        $insert = $pdo->prepare("INSERT INTO warehouse_locations (location_code, section, capacity) VALUES (:code, :section, 2)");
        foreach ($sampleLocations as $loc) {
            $section = explode('-', $loc)[0];
            $insert->execute(['code' => $loc, 'section' => $section]);
        }
        echo "[SUCCESS] Sample locations inserted.\n";
    }

    // 3. Update cargos table
    // Check if location_id column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM cargos LIKE 'location_id'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE cargos ADD COLUMN location_id INT NULL");
        $pdo->exec("ALTER TABLE cargos ADD CONSTRAINT fk_cargo_location FOREIGN KEY (location_id) REFERENCES warehouse_locations(id) ON DELETE SET NULL");
        echo "[SUCCESS] Column 'location_id' added to 'cargos'.\n";
    } else {
        echo "[INFO] Column 'location_id' already exists in 'cargos'.\n";
    }

    // Check if pallet_count column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM cargos LIKE 'pallet_count'");
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE cargos ADD COLUMN pallet_count INT DEFAULT 1");
        echo "[SUCCESS] Column 'pallet_count' added to 'cargos'.\n";
    }

    // Check if barcode index exists (simple check, or just try adding it and catch error)
    try {
        $pdo->exec("CREATE INDEX idx_cargo_barcode ON cargos(barcode)");
        echo "[SUCCESS] Index 'idx_cargo_barcode' created.\n";
    } catch (PDOException $e) {
        // Index likely exists
        echo "[INFO] Index on barcode might already exist or failed: " . $e->getMessage() . "\n";
    }

    // 4. Create Security Role if not exists
    // We don't have a distinct 'roles' table usually, it's an ENUM or string in 'users'.
    // We will verify we can add a user with role 'Security Controller'.
    // (Nothing to alter in DB schema for roles usually unless it's an ENUM column)
    $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'");
    $type = $stmt->fetch(PDO::FETCH_ASSOC)['Type'];
    if (strpos($type, 'Security Controller') === false && strpos($type, 'enum') !== false) {
        // If it is an ENUM, we need to alter it. Assuming it might be VARCHAR based on previous files, but let's check.
        // If it's VARCHAR, we are fine. If ENUM, we need to expand it.
        echo "[INFO] User role column type: $type. If it is ENUM and missing 'Security Controller', please accept manual alter.\n";
        // Attempt to alter if it looks like an enum
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('Administrator', 'Managing Director', 'Team Leader', 'Tally Clerk', 'Doc Clerk', 'Security Controller') NOT NULL");
        echo "[SUCCESS] Updated user role ENUM to include 'Security Controller'.\n";
    }

    echo "Migration Complete!\n";

} catch (PDOException $e) {
    die("[ERROR] Migration Failed: " . $e->getMessage() . "\n");
}
?>