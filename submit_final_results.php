<?php
require_once 'config.php';

header('Content-Type: application/json');

// Check if student is logged in
if (!isset($_SESSION['student_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

$student_id = $_SESSION['student_id'];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $exam_id = intval($_POST['exam_id']);
    $score = intval($_POST['score']);
    $total_questions = intval($_POST['total_questions']);
    $percentage = floatval($_POST['percentage']);
    $status = $conn->real_escape_string($_POST['status']);
    $time_taken = isset($_POST['time_taken']) ? intval($_POST['time_taken']) : 0;
    
    // Get student's department
    $student_query = "SELECT department_id FROM students WHERE id = $student_id";
    $student_result = $conn->query($student_query);
    $student = $student_result->fetch_assoc();
    $department_id = $student['department_id'];
    
    // Check if result already exists
    $check_query = "SELECT id FROM exam_results WHERE student_id = $student_id AND exam_id = $exam_id";
    $check_result = $conn->query($check_query);
    
    if ($check_result->num_rows > 0) {
        // Update existing result
        $update_query = "UPDATE exam_results SET 
                         score = $score, 
                         total_questions = $total_questions,
                         percentage = $percentage,
                         status = '$status',
                         time_taken = $time_taken,
                         exam_date = CURRENT_TIMESTAMP
                         WHERE student_id = $student_id AND exam_id = $exam_id";
        
        if ($conn->query($update_query)) {
            echo json_encode(['success' => true, 'message' => 'Results updated']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error updating results: ' . $conn->error]);
        }
    } else {
        // Insert new result
        $insert_query = "INSERT INTO exam_results (student_id, exam_id, department_id, score, total_questions, percentage, status, time_taken) 
                         VALUES ($student_id, $exam_id, $department_id, $score, $total_questions, $percentage, '$status', $time_taken)";
        
        if ($conn->query($insert_query)) {
            echo json_encode(['success' => true, 'message' => 'Results saved']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error saving results: ' . $conn->error]);
        }
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>

