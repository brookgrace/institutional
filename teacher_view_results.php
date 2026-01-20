<?php
require_once 'config.php';

// Check if teacher is logged in
if (!isset($_SESSION['teacher_id']) || empty($_SESSION['teacher_id'])) {
    header("Location: teacher_login.php");
    exit();
}

$teacher_id = intval($_SESSION['teacher_id']);

// Validate teacher_id is valid
if ($teacher_id <= 0) {
    session_destroy();
    header("Location: teacher_login.php");
    exit();
}

// Get teacher info
$teacher_query = "SELECT t.*, d.name as department_name FROM teachers t JOIN departments d ON t.department_id = d.id WHERE t.id = $teacher_id";
$teacher_result = $conn->query($teacher_query);

if (!$teacher_result) {
    die("Database error: " . $conn->error);
}

if ($teacher_result->num_rows == 0) {
    session_destroy();
    header("Location: teacher_login.php");
    exit();
}

$teacher = $teacher_result->fetch_assoc();

// Get parameters
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;

if ($exam_id == 0 || $student_id == 0) {
    header("Location: teacher_dashboard.php");
    exit();
}

// Verify exam belongs to teacher's department
$exam_check_query = "SELECT * FROM exams WHERE id = $exam_id AND department_id = {$teacher['department_id']}";
$exam_check_result = $conn->query($exam_check_query);
if ($exam_check_result->num_rows == 0) {
    header("Location: teacher_dashboard.php");
    exit();
}
$exam = $exam_check_result->fetch_assoc();

// Get student info
$student_query = "SELECT * FROM students WHERE id = $student_id AND department_id = {$teacher['department_id']}";
$student_result = $conn->query($student_query);
if ($student_result->num_rows == 0) {
    header("Location: teacher_dashboard.php");
    exit();
}
$student = $student_result->fetch_assoc();

// Get exam result
$result_query = "SELECT * FROM exam_results WHERE student_id = $student_id AND exam_id = $exam_id";
$result_result = $conn->query($result_query);
$result = $result_result->fetch_assoc();

if (!$result) {
    header("Location: teacher_dashboard.php");
    exit();
}

// Get all questions and student answers for THIS SPECIFIC EXAM ONLY
$questions_query = "SELECT q.*, sa.selected_answer, sa.is_correct 
                    FROM questions q 
                    LEFT JOIN student_answers sa ON q.id = sa.question_id AND sa.student_id = $student_id AND sa.exam_id = $exam_id
                    WHERE q.exam_id = $exam_id 
                    ORDER BY q.id";
$questions_result = $conn->query($questions_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Student Results - Offline Exam System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background-color: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #ddd;
        }
        .result-summary {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 5px;
            margin-bottom: 30px;
            text-align: center;
        }
        .result-summary h2 {
            margin-top: 0;
            color: <?php echo $result['status'] == 'PASS' ? 'green' : 'red'; ?>;
        }
        .stat-box {
            display: inline-block;
            margin: 10px 20px;
            padding: 15px;
            background-color: white;
            border-radius: 5px;
            min-width: 150px;
        }
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #007bff;
        }
        .stat-label {
            color: #666;
            font-size: 14px;
        }
        .question-item {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 15px;
        }
        .question-item.correct {
            border-left: 4px solid #28a745;
        }
        .question-item.incorrect {
            border-left: 4px solid #dc3545;
        }
        .question-item.unanswered {
            border-left: 4px solid #ffc107;
        }
        .question-text {
            font-weight: bold;
            margin-bottom: 10px;
        }
        .option {
            padding: 5px;
            margin: 5px 0;
        }
        .option.correct-answer {
            background-color: #d4edda;
            color: #155724;
            font-weight: bold;
        }
        .option.selected-answer {
            background-color: #fff3cd;
        }
        .option.selected-incorrect {
            background-color: #f8d7da;
            color: #721c24;
        }
        .answer-status {
            margin-top: 10px;
            padding: 10px;
            border-radius: 4px;
        }
        .answer-status.correct {
            background-color: #d4edda;
            color: #155724;
        }
        .answer-status.incorrect {
            background-color: #f8d7da;
            color: #721c24;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
            background-color: #007bff;
            color: white;
        }
        .btn:hover {
            background-color: #0056b3;
        }
        .info-box {
            background-color: #e7f3ff;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #007bff;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>Student Exam Results</h1>
                <p><strong>Exam:</strong> <?php echo htmlspecialchars($exam['title']); ?> | 
                   <strong>Student:</strong> <?php echo htmlspecialchars($student['full_name']); ?> (<?php echo htmlspecialchars($student['student_id']); ?>)</p>
            </div>
            <a href="teacher_dashboard.php" class="btn">Back to Dashboard</a>
        </div>

        <div class="info-box">
            <strong>Exam Information:</strong><br>
            Title: <?php echo htmlspecialchars($exam['title']); ?><br>
            Description: <?php echo htmlspecialchars($exam['description'] ? $exam['description'] : 'N/A'); ?><br>
            Time Limit: <?php echo $exam['time_limit_minutes']; ?> minutes
        </div>

        <div class="result-summary">
            <h2><?php echo $result['status'] == 'PASS' ? '✅ PASSED' : '❌ FAILED'; ?></h2>
            <div class="stat-box">
                <div class="stat-value"><?php echo $result['score']; ?>/<?php echo $result['total_questions']; ?></div>
                <div class="stat-label">Score</div>
            </div>
            <div class="stat-box">
                <div class="stat-value"><?php echo $result['percentage']; ?>%</div>
                <div class="stat-label">Percentage</div>
            </div>
            <div class="stat-box">
                <div class="stat-value"><?php echo date('Y-m-d H:i', strtotime($result['exam_date'])); ?></div>
                <div class="stat-label">Date Completed</div>
            </div>
        </div>

        <h2>Question Review (Exam: <?php echo htmlspecialchars($exam['title']); ?>)</h2>
        <?php 
        $question_num = 1;
        while ($question = $questions_result->fetch_assoc()): 
            $selected = $question['selected_answer'];
            $correct = $question['correct_answer'];
            $is_correct = $question['is_correct'];
            $item_class = '';
            if (!$selected) {
                $item_class = 'unanswered';
            } else if ($is_correct) {
                $item_class = 'correct';
            } else {
                $item_class = 'incorrect';
            }
        ?>
            <div class="question-item <?php echo $item_class; ?>">
                <div class="question-text">
                    Question <?php echo $question_num++; ?>: <?php echo htmlspecialchars($question['question_text']); ?>
                </div>
                <div class="options">
                    <div class="option <?php echo ($correct == 'A') ? 'correct-answer' : (($selected == 'A' && !$is_correct) ? 'selected-incorrect' : ''); ?>">
                        A. <?php echo htmlspecialchars($question['option_a']); ?>
                        <?php if ($correct == 'A'): ?><strong> (Correct Answer)</strong><?php endif; ?>
                        <?php if ($selected == 'A'): ?><strong> (Student's Answer)</strong><?php endif; ?>
                    </div>
                    <div class="option <?php echo ($correct == 'B') ? 'correct-answer' : (($selected == 'B' && !$is_correct) ? 'selected-incorrect' : ''); ?>">
                        B. <?php echo htmlspecialchars($question['option_b']); ?>
                        <?php if ($correct == 'B'): ?><strong> (Correct Answer)</strong><?php endif; ?>
                        <?php if ($selected == 'B'): ?><strong> (Student's Answer)</strong><?php endif; ?>
                    </div>
                    <div class="option <?php echo ($correct == 'C') ? 'correct-answer' : (($selected == 'C' && !$is_correct) ? 'selected-incorrect' : ''); ?>">
                        C. <?php echo htmlspecialchars($question['option_c']); ?>
                        <?php if ($correct == 'C'): ?><strong> (Correct Answer)</strong><?php endif; ?>
                        <?php if ($selected == 'C'): ?><strong> (Student's Answer)</strong><?php endif; ?>
                    </div>
                    <div class="option <?php echo ($correct == 'D') ? 'correct-answer' : (($selected == 'D' && !$is_correct) ? 'selected-incorrect' : ''); ?>">
                        D. <?php echo htmlspecialchars($question['option_d']); ?>
                        <?php if ($correct == 'D'): ?><strong> (Correct Answer)</strong><?php endif; ?>
                        <?php if ($selected == 'D'): ?><strong> (Student's Answer)</strong><?php endif; ?>
                    </div>
                </div>
                <div class="answer-status <?php echo $is_correct ? 'correct' : 'incorrect'; ?>">
                    <?php if (!$selected): ?>
                        <strong>Not Answered</strong>
                    <?php elseif ($is_correct): ?>
                        <strong>✓ Correct!</strong>
                    <?php else: ?>
                        <strong>✗ Incorrect</strong> - Student selected <?php echo $selected; ?>, but the correct answer is <?php echo $correct; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
</body>
</html>


