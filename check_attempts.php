<?php
require_once 'config.php';

$check = $conn->query("SHOW TABLES LIKE 'exam_attempts'");
if ($check && $check->num_rows > 0) {
    echo "EXISTS";
} else {
    echo "MISSING";
    // Attempt to create it
    $sql = "CREATE TABLE IF NOT EXISTS exam_attempts (
        exam_id INT NOT NULL,
        student_id INT NOT NULL,
        started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (exam_id, student_id)
    )";
    if ($conn->query($sql)) {
        echo " - CREATED";
    } else {
        echo " - FAILED: " . $conn->error;
    }
}
?>
