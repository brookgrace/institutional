<?php
require_once 'config.php';

header('Content-Type: application/json');

// Check if teacher is logged in
if (!isset($_SESSION['teacher_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$teacher_id = intval($_SESSION['teacher_id']);
$student_id = isset($_POST['student_id']) ? intval($_POST['student_id']) : 0;
$exam_id = isset($_POST['exam_id']) ? intval($_POST['exam_id']) : 0;
$minutes = isset($_POST['minutes']) ? intval($_POST['minutes']) : 0;

if ($student_id <= 0 || $exam_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid student or exam ID']);
    exit();
}

if ($minutes <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid time limit']);
    exit();
}

// Security: Verify teacher's department matches student's
$check_teacher = "SELECT department_id FROM teachers WHERE id = $teacher_id";
$conn->query($check_teacher); // Execute
$res1 = $conn->query($check_teacher);
$teacher_dept = $res1->fetch_assoc()['department_id'];

$check_student = "SELECT department_id FROM students WHERE id = $student_id";
$res2 = $conn->query($check_student);
if ($res2->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Student not found']);
    exit();
}
$student_dept = $res2->fetch_assoc()['department_id'];

if ($teacher_dept != $student_dept) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access to student']);
    exit();
}

// 1. Delete existing answers
$del_ans = "DELETE FROM student_answers WHERE student_id = $student_id AND exam_id = $exam_id";
if (!$conn->query($del_ans)) {
    echo json_encode(['success' => false, 'message' => 'Error clearing answers: ' . $conn->error]);
    exit();
}

// 2. Delete existing result (if any)
$del_res = "DELETE FROM exam_results WHERE student_id = $student_id AND exam_id = $exam_id";
if (!$conn->query($del_res)) {
    echo json_encode(['success' => false, 'message' => 'Error clearing result: ' . $conn->error]);
    exit();
}

// 3. Set custom time extension
$upsert_ext = "INSERT INTO exam_extensions (exam_id, student_id, extra_minutes) 
               VALUES ($exam_id, $student_id, $minutes) 
               ON DUPLICATE KEY UPDATE extra_minutes = $minutes";
               
if ($conn->query($upsert_ext)) {
    echo json_encode(['success' => true, 'message' => 'Exam restarted successfully for student']);
} else {
    echo json_encode(['success' => false, 'message' => 'Error setting time: ' . $conn->error]);
}
