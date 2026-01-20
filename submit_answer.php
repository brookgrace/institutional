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
    $question_id = intval($_POST['question_id']);
    $answer = $conn->real_escape_string($_POST['answer']);
    $exam_id = isset($_POST['exam_id']) ? intval($_POST['exam_id']) : 0;
    
    // Check if exam is already submitted/terminated
    if ($exam_id > 0) {
        $check_term = "SELECT id FROM exam_results WHERE student_id = $student_id AND exam_id = $exam_id";
        if ($conn->query($check_term)->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Exam terminated or already submitted']);
            exit();
        }
    }
    
    // Get question details to check if answer is correct
    $question_query = "SELECT * FROM questions WHERE id = $question_id";
    $question_result = $conn->query($question_query);
    
    if ($question_result->num_rows == 1) {
        $question = $question_result->fetch_assoc();
        $is_correct = ($answer === $question['correct_answer']) ? 1 : 0;
        
        // Get exam_id from question if not provided
        if ($exam_id == 0) {
            $exam_id = $question['exam_id'];
        }
        
        // Insert or update student answer
        $insert_query = "INSERT INTO student_answers (student_id, exam_id, question_id, selected_answer, is_correct) 
                         VALUES ($student_id, $exam_id, $question_id, '$answer', $is_correct)
                         ON DUPLICATE KEY UPDATE 
                         selected_answer = '$answer', 
                         is_correct = $is_correct,
                         answered_at = CURRENT_TIMESTAMP";
        
        if ($conn->query($insert_query)) {
            echo json_encode(['success' => true, 'message' => 'Answer saved', 'is_correct' => $is_correct]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Error saving answer: ' . $conn->error]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Question not found']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}
?>

