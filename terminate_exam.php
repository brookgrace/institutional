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

if ($student_id <= 0 || $exam_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid student or exam ID']);
    exit();
}

// Security: Verify teacher's department matches student's
$check_teacher = "SELECT department_id FROM teachers WHERE id = $teacher_id";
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

// Check if already finished
$check_result = "SELECT id FROM exam_results WHERE student_id = $student_id AND exam_id = $exam_id";
if ($conn->query($check_result)->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Exam already finished or terminated']);
    exit();
}

// Calculate current score
$score_query = "SELECT COUNT(*) as total_questions FROM questions WHERE exam_id = $exam_id";
$total = intval($conn->query($score_query)->fetch_assoc()['total_questions']);

$ans_query = "SELECT title FROM exams WHERE id = $exam_id";
// Just to verify exam exists, but we know it does if questions exist or we can skip.

$calc_query = "SELECT SUM(is_correct) as score, COUNT(*) as answered FROM student_answers WHERE student_id = $student_id AND exam_id = $exam_id";
$calc = $conn->query($calc_query)->fetch_assoc();
$score = intval($calc['score']);
$answered = intval($calc['answered']); // Not used for result row but interesting

$percentage = ($total > 0) ? round(($score / $total) * 100) : 0;

// Insert exam termination record
// Using status 'FAIL' as terminated is essentially a forced fail, or we can use custom status if column allows enum
$insert_query = "INSERT INTO exam_results (exam_id, student_id, department_id, score, total_questions, percentage, status, exam_date) 
                 VALUES ($exam_id, $student_id, $student_dept, $score, $total, $percentage, 'FAIL', CURRENT_TIMESTAMP)";

if ($conn->query($insert_query)) {
    echo json_encode(['success' => true, 'message' => 'Exam terminated successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
}
