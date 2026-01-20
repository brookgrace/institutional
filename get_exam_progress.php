<?php
require_once 'config.php';

header('Content-Type: application/json');

// Check if teacher is logged in
if (!isset($_SESSION['teacher_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit();
}

$teacher_id = intval($_SESSION['teacher_id']);
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if ($exam_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid exam ID']);
    exit();
}

// Verify exam belongs to teacher's department
$teacher_dept_query = "SELECT department_id FROM teachers WHERE id = $teacher_id";
$teacher_dept_result = $conn->query($teacher_dept_query);
$department_id = $teacher_dept_result->fetch_assoc()['department_id'];

$exam_check = "SELECT id, time_limit_minutes FROM exams WHERE id = $exam_id AND department_id = $department_id";
$exam_result = $conn->query($exam_check);

if ($exam_result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Exam not found or access denied']);
    exit();
}

$exam_info = $exam_result->fetch_assoc();

// Get total questions
$total_q_query = "SELECT COUNT(*) as count FROM questions WHERE exam_id = $exam_id";
$total_q_result = $conn->query($total_q_query);
$total_questions = intval($total_q_result->fetch_assoc()['count']);

if ($total_questions === 0) {
    echo json_encode(['success' => true, 'data' => []]);
    exit();
}

// Get all students in department
$students_query = "SELECT id, full_name, student_id FROM students WHERE department_id = $department_id ORDER BY full_name";
$students_result = $conn->query($students_query);

$student_progress = [];

while ($student = $students_result->fetch_assoc()) {
    $sid = $student['id'];
    
    // Check if finished
    $result_query = "SELECT score FROM exam_results WHERE student_id = $sid AND exam_id = $exam_id";
    $result_res = $conn->query($result_query);
    
    
    if ($result_res->num_rows > 0) {
        // Exam completed
        $score = $result_res->fetch_assoc()['score'];
        $status = 'Completed';
        $answered = $total_questions;
        $correct_count = $score; // Score is the number of correct answers
    } else {
        // Check progress
        $ans_query = "SELECT COUNT(*) as count, SUM(is_correct) as correct_count FROM student_answers WHERE student_id = $sid AND exam_id = $exam_id";
        $ans_res = $conn->query($ans_query);
        $ans_data = $ans_res->fetch_assoc();
        $answered = intval($ans_data['count']);
        $correct_count = intval($ans_data['correct_count']); // Will be 0 if null
        
        $correct_count = intval($ans_data['correct_count']); // Will be 0 if null
        
        // Calculate duration for In Progress
        $duration_str = '-';
        $dur_query = "SELECT TIMESTAMPDIFF(MINUTE, started_at, NOW()) as min_used FROM exam_attempts WHERE student_id = $sid AND exam_id = $exam_id";
        $dur_res = $conn->query($dur_query);
        if ($dur_res && $dur_res->num_rows > 0) {
            $mins = intval($dur_res->fetch_assoc()['min_used']);
            $duration_str = $mins . ' min';
        }

        if ($answered > 0) {
            $status = 'In Progress';
            $score = null;
        } else {
            $status = 'Not Started';
            $score = null;
            $correct_count = 0;
            $duration_str = '-';
        }
    }
    
    $student_progress[] = [
        'id' => $student['id'],
        'name' => $student['full_name'],
        'student_reg_id' => $student['student_id'],
        'status' => $status,
        'answered' => $answered,
        'total' => $total_questions,
        'score' => $score,
        'correct_running' => $correct_count,
        'duration' => $duration_str
    ];
}

echo json_encode(['success' => true, 'data' => $student_progress]);
