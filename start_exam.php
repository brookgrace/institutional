<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['student_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$student_id = $_SESSION['student_id'];
$exam_id = isset($_POST['exam_id']) ? intval($_POST['exam_id']) : 0;

if ($exam_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid exam ID']);
    exit();
}

// Insert start time if not exists
$sql = "INSERT INTO exam_attempts (exam_id, student_id, started_at) VALUES ($exam_id, $student_id, NOW()) ON DUPLICATE KEY UPDATE exam_id=exam_id";

if ($conn->query($sql)) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
}
?>
