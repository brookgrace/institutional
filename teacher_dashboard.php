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

// Check for SQL errors
if (!$teacher_result) {
    die("Database error: " . $conn->error);
}

if (!$teacher_result || $teacher_result->num_rows == 0) {
    session_destroy();
    header("Location: teacher_login.php");
    exit();
}

$teacher = $teacher_result->fetch_assoc();

// Get all students in teacher's department
$students_query = "SELECT s.*, d.name as department_name FROM students s JOIN departments d ON s.department_id = d.id WHERE s.department_id = {$teacher['department_id']} ORDER BY s.full_name";
$students_result = $conn->query($students_query);

// Get exam results for teacher's department
$filter_exam_id = isset($_GET['filter_exam_id']) ? intval($_GET['filter_exam_id']) : 0;
$filter_start_date = isset($_GET['filter_start_date']) ? trim($_GET['filter_start_date']) : '';
$filter_end_date = isset($_GET['filter_end_date']) ? trim($_GET['filter_end_date']) : '';

if ($filter_start_date !== '') {
    $start_dt = DateTime::createFromFormat('Y-m-d', $filter_start_date);
    if (!$start_dt || $start_dt->format('Y-m-d') !== $filter_start_date) {
        $filter_start_date = '';
    }
}

if ($filter_end_date !== '') {
    $end_dt = DateTime::createFromFormat('Y-m-d', $filter_end_date);
    if (!$end_dt || $end_dt->format('Y-m-d') !== $filter_end_date) {
        $filter_end_date = '';
    }
}

if ($filter_start_date !== '' && $filter_end_date !== '') {
    $start_ts = strtotime($filter_start_date);
    $end_ts = strtotime($filter_end_date);
    if ($start_ts !== false && $end_ts !== false && $start_ts > $end_ts) {
        $tmp = $filter_start_date;
        $filter_start_date = $filter_end_date;
        $filter_end_date = $tmp;
    }
}

$results_query = "SELECT er.*, s.full_name as student_name, s.student_id, s.id as actual_student_id, d.name as department_name, e.title as exam_title 
                  FROM exam_results er 
                  JOIN students s ON er.student_id = s.id 
                  JOIN departments d ON er.department_id = d.id 
                  JOIN exams e ON er.exam_id = e.id 
                  WHERE er.department_id = {$teacher['department_id']}";

if ($filter_exam_id > 0) {
    $results_query .= " AND er.exam_id = $filter_exam_id";
}

if ($filter_start_date !== '') {
    $escaped_start = $conn->real_escape_string($filter_start_date);
    $results_query .= " AND DATE(er.exam_date) >= '$escaped_start'";
}

if ($filter_end_date !== '') {
    $escaped_end = $conn->real_escape_string($filter_end_date);
    $results_query .= " AND DATE(er.exam_date) <= '$escaped_end'";
}

$results_query .= " ORDER BY er.exam_date DESC";
$results_result = $conn->query($results_query);

$filter_exams = [];
$filter_exams_result = $conn->query("SELECT id, title FROM exams WHERE department_id = {$teacher['department_id']} ORDER BY title");
if ($filter_exams_result) {
    while ($row = $filter_exams_result->fetch_assoc()) {
        $filter_exams[] = $row;
    }
}

$filter_exam_title = '';
foreach ($filter_exams as $exam_option) {
    if ($exam_option['id'] == $filter_exam_id) {
        $filter_exam_title = $exam_option['title'];
        break;
    }
}

$filters_applied = ($filter_exam_id > 0) || ($filter_start_date !== '') || ($filter_end_date !== '');

// Get exams for teacher's department
$exams_query = "SELECT e.*, COUNT(q.id) as question_count 
                FROM exams e 
                LEFT JOIN questions q ON e.id = q.exam_id 
                WHERE e.department_id = {$teacher['department_id']} 
                GROUP BY e.id 
                ORDER BY e.created_at DESC";
$exams_result = $conn->query($exams_query);

// Get total questions count for teacher's department (for dashboard stats only)
$questions_count_query = "SELECT COUNT(*) as count FROM questions WHERE department_id = {$teacher['department_id']}";
$questions_count_result = $conn->query($questions_count_query);
$questions_count = $questions_count_result->fetch_assoc()['count'];

$new_exam_id = null;
$total_questions = 0;
$new_exam_title = '';

// Handle exam creation
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_exam'])) {
    $exam_title = $conn->real_escape_string($_POST['exam_title']);
    $exam_description = $conn->real_escape_string($_POST['exam_description']);
    $time_limit = intval($_POST['time_limit_minutes']);
    $total_questions = intval($_POST['total_questions']);
    
    if ($time_limit <= 0) {
        $error_message = "Time limit must be greater than 0";
    } elseif ($total_questions <= 0) {
        $error_message = "Total questions must be greater than 0";
    } else {
        $insert_exam_query = "INSERT INTO exams (title, description, department_id, time_limit_minutes, created_by) 
                             VALUES ('$exam_title', '$exam_description', {$teacher['department_id']}, $time_limit, $teacher_id)";
        
        if ($conn->query($insert_exam_query)) {
            $new_exam_id = $conn->insert_id;
            $new_exam_title = $exam_title;
            $success_message = "Exam created successfully! Now add your questions below.";
            // Refresh exams list
            $exams_result = $conn->query($exams_query);
        } else {
            $error_message = "Error creating exam: " . $conn->error;
        }
    }
}

// Handle bulk question submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_all_questions'])) {
    $exam_id = intval($_POST['exam_id']);
    $total_questions = intval($_POST['total_questions']);
    $questions_added = 0;
    $errors = [];
    
    if ($exam_id <= 0) {
        $error_message = "Invalid exam ID";
    } else {
        for ($i = 1; $i <= $total_questions; $i++) {
            $question_text = isset($_POST["question_text_$i"]) ? $conn->real_escape_string($_POST["question_text_$i"]) : '';
            $option_a = isset($_POST["option_a_$i"]) ? $conn->real_escape_string($_POST["option_a_$i"]) : '';
            $option_b = isset($_POST["option_b_$i"]) ? $conn->real_escape_string($_POST["option_b_$i"]) : '';
            $option_c = isset($_POST["option_c_$i"]) ? $conn->real_escape_string($_POST["option_c_$i"]) : '';
            $option_d = isset($_POST["option_d_$i"]) ? $conn->real_escape_string($_POST["option_d_$i"]) : '';
            $correct_answer = isset($_POST["correct_answer_$i"]) ? $conn->real_escape_string($_POST["correct_answer_$i"]) : '';
            
            if (!empty($question_text) && !empty($option_a) && !empty($option_b) && !empty($option_c) && !empty($option_d) && !empty($correct_answer)) {
                $insert_query = "INSERT INTO questions (exam_id, department_id, question_text, option_a, option_b, option_c, option_d, correct_answer, created_by) 
                                 VALUES ($exam_id, {$teacher['department_id']}, '$question_text', '$option_a', '$option_b', '$option_c', '$option_d', '$correct_answer', $teacher_id)";
                
                if ($conn->query($insert_query)) {
                    $questions_added++;
                } else {
                    $errors[] = "Error adding question $i: " . $conn->error;
                }
            }
        }
        
        if ($questions_added > 0) {
            $success_message = "$questions_added question(s) added successfully!";
            if (count($errors) > 0) {
                $error_message = implode("<br>", $errors);
            }
            // Refresh questions count
            $questions_count_result = $conn->query($questions_count_query);
            $questions_count = $questions_count_result->fetch_assoc()['count'];
            // Clear the form
            $new_exam_id = null;
            $total_questions = 0;
        } else {
            $error_message = "No questions were added. Please fill in all required fields.";
        }
    }
}

// Handle single question submission (for backward compatibility)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_question'])) {
    $exam_id = intval($_POST['exam_id']);
    $question_text = $conn->real_escape_string($_POST['question_text']);
    $option_a = $conn->real_escape_string($_POST['option_a']);
    $option_b = $conn->real_escape_string($_POST['option_b']);
    $option_c = $conn->real_escape_string($_POST['option_c']);
    $option_d = $conn->real_escape_string($_POST['option_d']);
    $correct_answer = $conn->real_escape_string($_POST['correct_answer']);
    
    if ($exam_id <= 0) {
        $error_message = "Please select an exam";
    } else {
        $insert_query = "INSERT INTO questions (exam_id, department_id, question_text, option_a, option_b, option_c, option_d, correct_answer, created_by) 
                         VALUES ($exam_id, {$teacher['department_id']}, '$question_text', '$option_a', '$option_b', '$option_c', '$option_d', '$correct_answer', $teacher_id)";
        
        if ($conn->query($insert_query)) {
            $success_message = "Question added successfully!";
            // Refresh questions count
            $questions_count_result = $conn->query($questions_count_query);
            $questions_count = $questions_count_result->fetch_assoc()['count'];
        } else {
            $error_message = "Error adding question: " . $conn->error;
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valid_csrf = isset($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);

    if ($valid_csrf && isset($_POST['add_department'])) {
        $dept_name = trim($_POST['department_name'] ?? '');
        if ($dept_name === '') {
            $error_message = "Department name is required";
        } else {
            $dept_name_esc = $conn->real_escape_string($dept_name);
            $insert_dept = "INSERT INTO departments (name) VALUES ('$dept_name_esc')";
            if ($conn->query($insert_dept)) {
                $success_message = "Department added successfully";
            } else {
                $error_message = "Error adding department: " . $conn->error;
            }
        }
    }

    if ($valid_csrf && isset($_POST['delete_department'])) {
        $dept_id = intval($_POST['department_id'] ?? 0);
        if ($dept_id <= 0) {
            $error_message = "Invalid department";
        } elseif ($dept_id === intval($teacher['department_id'])) {
            $error_message = "You cannot delete your own department";
        } else {
            $has_relations = false;
            $chk1 = $conn->query("SELECT 1 FROM teachers WHERE department_id = $dept_id LIMIT 1");
            $chk2 = $conn->query("SELECT 1 FROM students WHERE department_id = $dept_id LIMIT 1");
            $chk3 = $conn->query("SELECT 1 FROM exams WHERE department_id = $dept_id LIMIT 1");
            if (($chk1 && $chk1->num_rows > 0) || ($chk2 && $chk2->num_rows > 0) || ($chk3 && $chk3->num_rows > 0)) {
                $has_relations = true;
            }
            if ($has_relations) {
                $error_message = "Cannot delete department with existing teachers, students, or exams";
            } else {
                if ($conn->query("DELETE FROM departments WHERE id = $dept_id")) {
                    $success_message = "Department deleted";
                } else {
                    $error_message = "Error deleting department: " . $conn->error;
                }
            }
        }
    }

    if ($valid_csrf && isset($_POST['delete_student'])) {
        $sid = intval($_POST['student_id'] ?? 0);
        if ($sid > 0) {
            $own = $conn->query("SELECT id FROM students WHERE id = $sid AND department_id = {$teacher['department_id']} LIMIT 1");
            if ($own && $own->num_rows === 1) {
                if ($conn->query("DELETE FROM students WHERE id = $sid")) {
                    $success_message = "Student deleted";
                } else {
                    $error_message = "Error deleting student: " . $conn->error;
                }
            } else {
                $error_message = "Unauthorized or invalid student";
            }
        } else {
            $error_message = "Invalid student";
        }
    }

    if ($valid_csrf && isset($_POST['add_student'])) {
        $student_full_name = trim($_POST['student_full_name'] ?? '');
        $student_reg_id = trim($_POST['student_reg_id'] ?? '');
        $student_username = trim($_POST['student_username'] ?? '');
        $student_email = trim($_POST['student_email'] ?? '');
        $student_password = $_POST['student_password'] ?? '';
        $student_confirm_password = $_POST['student_confirm_password'] ?? '';

        if ($student_full_name === '' || $student_reg_id === '' || $student_username === '' || $student_password === '') {
            $error_message = "Student ID, username, name and password are required";
        } elseif ($student_password !== $student_confirm_password) {
            $error_message = "Passwords do not match";
        } elseif (strlen($student_password) < 6) {
            $error_message = "Password must be at least 6 characters long";
        } else {
            $full_name_esc = $conn->real_escape_string($student_full_name);
            $reg_id_esc = $conn->real_escape_string($student_reg_id);
            $username_esc = $conn->real_escape_string($student_username);
            $email_esc = $student_email !== '' ? $conn->real_escape_string($student_email) : null;

            $check_id_sql = "SELECT id FROM students WHERE student_id = '$reg_id_esc' LIMIT 1";
            $check_user_sql = "SELECT id FROM students WHERE username = '$username_esc' LIMIT 1";
            $check_id_res = $conn->query($check_id_sql);
            $check_user_res = $conn->query($check_user_sql);

            if (($check_id_res && $check_id_res->num_rows > 0) || ($check_user_res && $check_user_res->num_rows > 0)) {
                $error_message = "A student with this ID or username already exists";
            } else {
                $hashed_password = password_hash($student_password, PASSWORD_DEFAULT);
                $insert_sql = "INSERT INTO students (student_id, username, password, full_name, email, department_id) VALUES (" .
                              "'$reg_id_esc', '$username_esc', '$hashed_password', '$full_name_esc', " .
                              ($email_esc !== null ? "'$email_esc'" : "NULL") . ", {$teacher['department_id']})";
                if ($conn->query($insert_sql)) {
                    $success_message = "Student registered successfully";
                } else {
                    $error_message = "Error registering student: " . $conn->error;
                }
            }
        }
    }

    if ($valid_csrf && isset($_POST['upload_students'])) {
        if (!isset($_FILES['students_file']) || $_FILES['students_file']['error'] !== UPLOAD_ERR_OK) {
            $error_message = "Please select a valid Excel/CSV file";
        } else {
            $tmpName = $_FILES['students_file']['tmp_name'];
            $handle = fopen($tmpName, 'r');
            if ($handle === false) {
                $error_message = "Unable to read uploaded file";
            } else {
                $added = 0;
                $skipped = 0;
                $line = 0;
                while (($data = fgetcsv($handle)) !== false) {
                    $line++;
                    if ($line === 1) {
                        continue; // header
                    }
                    if (count($data) < 2) {
                        $skipped++;
                        continue;
                    }
                    $csv_id = trim($data[0] ?? '');
                    $csv_name = trim($data[1] ?? '');
                    $csv_username = isset($data[2]) ? trim($data[2]) : '';
                    $csv_email = isset($data[3]) ? trim($data[3]) : '';
                    $csv_password = isset($data[4]) ? trim($data[4]) : '';

                    if ($csv_id === '' || $csv_name === '') {
                        $skipped++;
                        continue;
                    }

                    $reg_id_esc = $conn->real_escape_string($csv_id);
                    $full_name_esc = $conn->real_escape_string($csv_name);
                    $username_esc = $conn->real_escape_string($csv_username !== '' ? $csv_username : $csv_id);
                    $email_esc = $csv_email !== '' ? $conn->real_escape_string($csv_email) : null;
                    $pwd_source = $csv_password !== '' ? $csv_password : $csv_id;
                    $hashed_password = password_hash($pwd_source, PASSWORD_DEFAULT);

                    $check_id_sql = "SELECT id FROM students WHERE student_id = '$reg_id_esc' LIMIT 1";
                    $check_user_sql = "SELECT id FROM students WHERE username = '$username_esc' LIMIT 1";
                    $check_id_res = $conn->query($check_id_sql);
                    $check_user_res = $conn->query($check_user_sql);
                    if (($check_id_res && $check_id_res->num_rows > 0) || ($check_user_res && $check_user_res->num_rows > 0)) {
                        $skipped++;
                        continue;
                    }

                    $insert_sql = "INSERT INTO students (student_id, username, password, full_name, email, department_id) VALUES (" .
                                  "'$reg_id_esc', '$username_esc', '$hashed_password', '$full_name_esc', " .
                                  ($email_esc !== null ? "'$email_esc'" : "NULL") . ", {$teacher['department_id']})";
                    if ($conn->query($insert_sql)) {
                        $added++;
                    } else {
                        $skipped++;
                    }
                }
                fclose($handle);
                if ($added > 0) {
                    $success_message = "Uploaded $added student(s). Skipped $skipped row(s).";
                } else {
                    $error_message = "No students were imported. Please check the file format.";
                }
            }
        }
    }

    if ($valid_csrf && isset($_POST['delete_exam'])) {
        $eid = intval($_POST['exam_id'] ?? 0);
        if ($eid > 0) {
            $own = $conn->query("SELECT id FROM exams WHERE id = $eid AND department_id = {$teacher['department_id']} LIMIT 1");
            if ($own && $own->num_rows === 1) {
                if ($conn->query("DELETE FROM exams WHERE id = $eid")) {
                    $success_message = "Exam deleted";
                } else {
                    $error_message = "Error deleting exam: " . $conn->error;
                }
            } else {
                $error_message = "Unauthorized or invalid exam";
            }
        } else {
            $error_message = "Invalid exam";
        }
    }

    if (isset($success_message) || isset($error_message)) {
        $students_result = $conn->query($students_query);
        $exams_result = $conn->query($exams_query);
        $results_result = $conn->query($results_query);
    }
}

$departments_result = $conn->query("SELECT id, name FROM departments ORDER BY name");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard - Offline Exam System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            max-width: 1200px;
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
        .logout-btn {
            background-color: #dc3545;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
        }
        .logout-btn:hover {
            background-color: #c82333;
        }
        .dashboard-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .stat-card {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 5px;
            text-align: center;
            border: 1px solid #dee2e6;
        }
        .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #007bff;
        }
        .section {
            margin-bottom: 30px;
        }
        .section h2 {
            color: #333;
            margin-bottom: 15px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f8f9fa;
            font-weight: bold;
        }
        tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        input[type="text"], textarea, select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
        }
        textarea {
            height: 80px;
            resize: vertical;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        .btn {
            background-color: #007bff;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        .btn:hover {
            background-color: #0056b3;
        }
        .btn-success {
            background-color: #28a745;
        }
        .btn-success:hover {
            background-color: #1e7e34;
        }
        .alert {
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 4px;
        }
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .questions-form-container {
            max-height: 600px;
            overflow-y: auto;
            border: 1px solid #ddd;
            padding: 20px;
            border-radius: 5px;
            background-color: #f9f9f9;
            margin-top: 20px;
        }
        .question-block {
            background-color: white;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 5px;
            border: 2px solid #e0e0e0;
        }
        .question-block h3 {
            margin-top: 0;
            color: #007bff;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
        }
        .question-block textarea {
            min-height: 60px;
        }
        .question-options {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-top: 10px;
        }
        .question-options .form-group {
            margin-bottom: 10px;
        }
        .correct-answer-select {
            margin-top: 10px;
        }
        .action-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 30px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
            border: 1px solid #dee2e6;
        }
        .action-btn {
            padding: 12px 24px;
            border: none;
            border-radius: 5px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s;
            background-color: #6c757d;
            color: white;
        }
        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        .action-btn.active {
            background-color: #007bff;
        }
        .action-btn.create-exam {
            background-color: #28a745;
        }
        .action-btn.create-exam:hover {
            background-color: #1e7e34;
        }
        .action-btn.view-results {
            background-color: #17a2b8;
        }
        .action-btn.view-results:hover {
            background-color: #138496;
        }
        .action-btn.view-students {
            background-color: #ffc107;
            color: #333;
        }
        .action-btn.view-students:hover {
            background-color: #e0a800;
        }
        .action-btn.view-exams {
            background-color: #6f42c1;
        }
        .action-btn.view-exams:hover {
            background-color: #5a32a3;
        }
        .action-btn.add-question {
            background-color: #fd7e14;
        }
        .action-btn.add-question:hover {
            background-color: #dc6502;
        }
        .action-section {
            display: none;
        }
        .action-section.active {
            display: block;
        }
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            padding: 15px;
            border-radius: 5px;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
            min-width: 180px;
        }
        .filter-group label {
            font-weight: bold;
            color: #555;
            margin-bottom: 5px;
        }
        .filter-group input[type="date"],
        .filter-group select {
            padding: 8px;
        }
        .filter-actions {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }
        .filter-actions .btn {
            padding: 10px 20px;
        }
        .filter-reset {
            color: #dc3545;
            text-decoration: none;
            font-weight: bold;
            margin-top: 12px;
        }
        .filter-reset:hover {
            text-decoration: underline;
        }
        .filter-summary {
            margin-bottom: 15px;
            padding: 12px;
            background-color: #eef9ff;
            border-left: 4px solid #17a2b8;
            border-radius: 4px;
            color: #055160;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .filter-summary strong {
            margin-right: 10px;
        }
        /* Sidebar layout */
        .page {
            display: grid;
            grid-template-columns: 260px 1fr;
            gap: 20px;
        }
        .sidebar {
            background: #ffffff;
            border: 1px solid #dee2e6;
            border-radius: 6px;
            padding: 16px;
            height: calc(100vh - 40px);
            position: sticky;
            top: 20px;
        }
        .sidebar h3 {
            margin: 0 0 12px 0;
            font-size: 16px;
            color: #333;
        }
        .nav-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .nav-btn {
            width: 100%;
            text-align: left;
            background: #f8f9fa;
            color: #333;
            border: 1px solid #dee2e6;
            padding: 10px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
        }
        .nav-btn:hover { background: #eef2f7; }
        .nav-btn.active { background: #007bff; color: #fff; border-color: #007bff; }
        .sidebar .separator { margin: 12px 0; border-top: 1px solid #eee; }
        .main { min-width: 0; }
    </style>
</head>
<body>
    <div class="page">
      <aside class="sidebar">
        <h3>Navigation</h3>
        <div class="nav-list">
          <button class="nav-btn" data-target="create-exam" onclick="showSection('create-exam', this)">📝 Create Exam</button>
          <button class="nav-btn" data-target="view-exams" onclick="showSection('view-exams', this)">📋 View Exams</button>
          <button class="nav-btn" data-target="add-question" onclick="showSection('add-question', this)">➕ Add Question</button>
          <button class="nav-btn" data-target="view-results" onclick="showSection('view-results', this)">📊 View Results</button>
          <button class="nav-btn" data-target="monitor-exam" onclick="showSection('monitor-exam', this)">📡 Monitor Exam</button>
          <button class="nav-btn" data-target="view-students" onclick="showSection('view-students', this)">👥 View Students</button>
          <button class="nav-btn" data-target="register-student" onclick="showSection('register-student', this)">➕ Register Student</button>
          <button class="nav-btn" data-target="manage-departments" onclick="showSection('manage-departments', this)">🏢 Manage Departments</button>
          <div class="separator"></div>
          <a href="teacher_register.php" class="nav-btn" style="display:block; text-decoration:none; text-align:center;">👨‍🏫 Register Teacher</a>
        </div>
      </aside>
      <div class="main">
        <div class="container">
        <div class="header">
            <div>
                <h1>Teacher Dashboard</h1>
                <p>Welcome, <?php echo $teacher['full_name']; ?> | Department: <?php echo $teacher['department_name']; ?></p>
            </div>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>

        <?php if (isset($success_message)): ?>
            <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-number"><?php echo $students_result->num_rows; ?></div>
                <div>Total Students</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $questions_count; ?></div>
                <div>Total Questions</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $results_result->num_rows; ?></div>
                <div>Exam Results</div>
            </div>
        </div>

        <!-- Navigation moved to left sidebar -->

        <!-- Create Exam Section -->
        <div id="create-exam" class="action-section active">
        <div class="section">
            <div class="section-header">
                <h2>Create New Exam</h2>
            </div>
            <form method="POST" id="examForm">
                <div class="form-group">
                    <label for="exam_title">Exam Title:</label>
                    <input type="text" name="exam_title" id="exam_title" required>
                </div>
                <div class="form-group">
                    <label for="exam_description">Description (Optional):</label>
                    <textarea name="exam_description" id="exam_description"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="time_limit_minutes">Time Limit (minutes):</label>
                        <input type="number" name="time_limit_minutes" id="time_limit_minutes" min="1" required>
                    </div>
                    <div class="form-group">
                        <label for="total_questions">Total Questions:</label>
                        <input type="number" name="total_questions" id="total_questions" min="1" required>
                    </div>
                </div>
                <button type="submit" name="create_exam" class="btn btn-success">Create Exam</button>
            </form>
            
            <?php if ($new_exam_id && $total_questions > 0): ?>
            <div class="questions-form-container">
                <h2 style="margin-top: 0;">Add Questions to: <?php echo htmlspecialchars($new_exam_title); ?></h2>
                <form method="POST" id="questionsForm">
                    <input type="hidden" name="exam_id" value="<?php echo $new_exam_id; ?>">
                    <input type="hidden" name="total_questions" value="<?php echo $total_questions; ?>">
                    
                    <?php for ($i = 1; $i <= $total_questions; $i++): ?>
                    <div class="question-block">
                        <h3>Question <?php echo $i; ?></h3>
                        <div class="form-group">
                            <label>Question Text:</label>
                            <textarea name="question_text_<?php echo $i; ?>" required></textarea>
                        </div>
                        <div class="question-options">
                            <div class="form-group">
                                <label>Option A:</label>
                                <input type="text" name="option_a_<?php echo $i; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Option B:</label>
                                <input type="text" name="option_b_<?php echo $i; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Option C:</label>
                                <input type="text" name="option_c_<?php echo $i; ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Option D:</label>
                                <input type="text" name="option_d_<?php echo $i; ?>" required>
                            </div>
                        </div>
                        <div class="form-group correct-answer-select">
                            <label>Correct Answer:</label>
                            <select name="correct_answer_<?php echo $i; ?>" required>
                                <option value="">-- Select --</option>
                                <option value="A">Option A</option>
                                <option value="B">Option B</option>
                                <option value="C">Option C</option>
                                <option value="D">Option D</option>
                            </select>
                        </div>
                    </div>
                    <?php endfor; ?>
                    
                    <div style="text-align: center; margin-top: 20px;">
                        <button type="submit" name="add_all_questions" class="btn btn-success" style="padding: 15px 40px; font-size: 16px;">Add All Questions</button>
                    </div>
                </form>
            </div>
            <?php endif; ?>
        </div>
        </div>

        <!-- View Exams Section -->
        <div id="view-exams" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>My Exams</h2>
            </div>
            <?php if ($exams_result->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Description</th>
                            <th>Time Limit</th>
                            <th>Questions</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $exams_result->data_seek(0); // Reset pointer
                        while ($exam = $exams_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($exam['title']); ?></td>
                                <td><?php echo htmlspecialchars($exam['description']); ?></td>
                                <td><?php echo $exam['time_limit_minutes']; ?> minutes</td>
                                <td><?php echo $exam['question_count']; ?></td>
                                <td><?php echo $exam['is_active'] ? 'Active' : 'Inactive'; ?></td>
                                <td><?php echo date('Y-m-d', strtotime($exam['created_at'])); ?></td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Delete this exam? This will remove its questions and results.');" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="exam_id" value="<?php echo intval($exam['id']); ?>">
                                        <button type="submit" name="delete_exam" class="btn" style="background-color:#dc3545; color:#fff; padding:5px 10px; border-radius:3px;">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No exams created yet. Create your first exam above.</p>
            <?php endif; ?>
        </div>
        </div>

        <!-- Add Question Section -->
        <div id="add-question" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>Add New Question</h2>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label for="exam_id">Select Exam:</label>
                    <select name="exam_id" required>
                        <option value="">-- Select Exam --</option>
                        <?php 
                        $exams_result->data_seek(0); // Reset pointer
                        while ($exam = $exams_result->fetch_assoc()): ?>
                            <option value="<?php echo $exam['id']; ?>">
                                <?php echo htmlspecialchars($exam['title']); ?> (<?php echo $exam['time_limit_minutes']; ?> min)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="question_text">Question:</label>
                    <textarea name="question_text" required></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="option_a">Option A:</label>
                        <input type="text" name="option_a" required>
                    </div>
                    <div class="form-group">
                        <label for="option_b">Option B:</label>
                        <input type="text" name="option_b" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="option_c">Option C:</label>
                        <input type="text" name="option_c" required>
                    </div>
                    <div class="form-group">
                        <label for="option_d">Option D:</label>
                        <input type="text" name="option_d" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="correct_answer">Correct Answer:</label>
                    <select name="correct_answer" required>
                        <option value="A">Option A</option>
                        <option value="B">Option B</option>
                        <option value="C">Option C</option>
                        <option value="D">Option D</option>
                    </select>
                </div>
                <button type="submit" name="add_question" class="btn btn-success">Add Question</button>
            </form>
        </div>
        </div>

        <!-- View Results Section -->
        <div id="view-results" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>Student Results</h2>
            </div>
            <form method="GET" action="teacher_dashboard.php#view-results" class="filter-form">
                <div class="filter-group">
                    <label for="filter_exam_id">Exam</label>
                    <select name="filter_exam_id" id="filter_exam_id">
                        <option value="">All Exams</option>
                        <?php foreach ($filter_exams as $exam_option): ?>
                            <option value="<?php echo $exam_option['id']; ?>" <?php echo $filter_exam_id == $exam_option['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($exam_option['title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="filter_start_date">Exam Date (From)</label>
                    <input type="date" name="filter_start_date" id="filter_start_date" value="<?php echo htmlspecialchars($filter_start_date); ?>">
                </div>
                <div class="filter-group">
                    <label for="filter_end_date">Exam Date (To)</label>
                    <input type="date" name="filter_end_date" id="filter_end_date" value="<?php echo htmlspecialchars($filter_end_date); ?>">
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn">Apply Filter</button>
                    <a href="teacher_dashboard.php#view-results" class="filter-reset">Reset</a>
                </div>
            </form>
            <?php if ($filters_applied): ?>
                <div class="filter-summary">
                    <div>
                        <strong>Active Filters:</strong>
                        <?php
                            $summary_parts = [];
                            if ($filter_exam_title !== '') {
                                $summary_parts[] = 'Exam: ' . htmlspecialchars($filter_exam_title);
                            }
                            if ($filter_start_date !== '') {
                                $summary_parts[] = 'From ' . date('M d, Y', strtotime($filter_start_date));
                            }
                            if ($filter_end_date !== '') {
                                $summary_parts[] = 'To ' . date('M d, Y', strtotime($filter_end_date));
                            }
                            echo implode(' | ', $summary_parts);
                        ?>
                    </div>
                    <div><strong><?php echo $results_result ? $results_result->num_rows : 0; ?></strong> result(s)</div>
                </div>
            <?php endif; ?>
            <table>
                <thead>
                    <tr>
                        <th>Exam Title</th>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Score</th>
                        <th>Total Questions</th>
                        <th>Percentage</th>
                        <th>Status</th>
                        <th>Exam Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($results_result->num_rows > 0): ?>
                        <?php 
                        // Reset result pointer
                        $results_result->data_seek(0);
                        while ($result = $results_result->fetch_assoc()): 
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($result['exam_title']); ?></td>
                                <td><?php echo $result['student_id']; ?></td>
                                <td><?php echo $result['student_name']; ?></td>
                                <td><?php echo $result['score']; ?></td>
                                <td><?php echo $result['total_questions']; ?></td>
                                <td><?php echo $result['percentage']; ?>%</td>
                                <td>
                                    <span style="color: <?php echo $result['status'] == 'PASS' ? 'green' : 'red'; ?>">
                                        <?php echo $result['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo date('Y-m-d H:i', strtotime($result['exam_date'])); ?></td>
                                <td style="white-space:nowrap;">
                                    <a href="teacher_view_results.php?exam_id=<?php echo $result['exam_id']; ?>&student_id=<?php echo $result['actual_student_id']; ?>" 
                                       class="btn" 
                                       style="padding: 5px 10px; font-size: 12px; background-color: #28a745; color: white; text-decoration: none; border-radius: 3px; margin-right:5px;">
                                        View Details
                                    </a>
                                    <button type="button" class="btn" style="padding:5px 10px; font-size:12px; background-color:#6c757d; color:#fff; border-radius:3px;" onclick="printResultsPage()">
                                        Print Result
                                    </button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" style="text-align: center;">No exam results found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        </div>

        <!-- View Students Section -->
        <div id="view-students" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>Students in Your Department</h2>
            </div>

          

            <div style="margin-bottom:10px; display:flex; justify-content:flex-end; align-items:center; gap:8px;">
                <label for="students-per-page" style="margin:0;">Rows per page:</label>
                <select id="students-per-page" style="width:auto; padding:4px 8px;">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                    <option value="0">All</option>
                </select>
            </div>

            <table id="students-table">
                <thead>
                    <tr>
                        <th>Student ID</th>
                        <th>Student Name</th>
                        <th>Department</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($students_result->num_rows > 0): ?>
                        <?php while ($student = $students_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $student['student_id']; ?></td>
                                <td><?php echo $student['full_name']; ?></td>
                                <td><?php echo $student['department_name']; ?></td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Delete this student? All their records will be removed.');" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="student_id" value="<?php echo intval($student['id']); ?>">
                                        <button type="submit" name="delete_student" class="btn" style="background-color:#dc3545; color:#fff; padding:5px 10px; border-radius:3px;">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align: center;">No students found in your department</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        </div>

<!-- register Students Section -->
        <div id="register-student" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>Register Students in Your Department</h2>
            </div>

            <form method="POST" style="margin-bottom:20px; display:grid; grid-template-columns:2fr 1fr; gap:20px; align-items:flex-start;" enctype="multipart/form-data">
                <div>
                    <div class="form-group">
                        <label for="student_reg_id">Student ID / Registration Number</label>
                        <input type="text" id="student_reg_id" name="student_reg_id" placeholder="e.g. STU-001">
                    </div>
                    <div class="form-group">
                        <label for="student_username">Username</label>
                        <input type="text" id="student_username" name="student_username" placeholder="Login username">
                    </div>
                    <div class="form-group">
                        <label for="student_full_name">Full Name</label>
                        <input type="text" id="student_full_name" name="student_full_name" placeholder="e.g. John Doe">
                    </div>
                    <div class="form-group">
                        <label for="student_email">Email (optional)</label>
                        <input type="email" id="student_email" name="student_email" placeholder="student@example.com">
                    </div>
                    <div class="form-group">
                        <label for="student_password">Password</label>
                        <input type="password" id="student_password" name="student_password" placeholder="Minimum 6 characters">
                    </div>
                    <div class="form-group">
                        <label for="student_confirm_password">Confirm Password</label>
                        <input type="password" id="student_confirm_password" name="student_confirm_password" placeholder="Re-type password">
                    </div>
                </div>
                <div>
                    <div class="form-group">
                        <label for="students_file">Bulk Register (Excel/CSV)</label>
                        <input type="file" id="students_file" name="students_file" accept=".csv, application/vnd.ms-excel, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                        <small>File format: header row, then: StudentID, FullName, Username (optional), Email (optional), Password (optional).</small>
                    </div>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div style="display:flex; gap:10px;">
                        <button type="submit" name="add_student" class="btn btn-success">Register One</button>
                        <button type="submit" name="upload_students" class="btn">Upload File</button>
                    </div>
                </div>
            </form>

            
        </div>
        </div>


        <div id="manage-departments" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>Manage Departments</h2>
            </div>

            <form method="POST" style="margin-bottom:15px; display:flex; gap:10px; align-items:flex-end;">
                <div class="form-group" style="flex:1;">
                    <label for="department_name">New Department Name</label>
                    <input type="text" id="department_name" name="department_name" required>
                </div>
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <button type="submit" name="add_department" class="btn btn-success">Add Department</button>
            </form>

            <?php if ($departments_result && $departments_result->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $departments_result->data_seek(0); while ($dept = $departments_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($dept['name']); ?></td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Delete department \'' + '<?php echo addslashes($dept['name']); ?>' + '\'?');" style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="department_id" value="<?php echo intval($dept['id']); ?>">
                                        <button type="submit" name="delete_department" class="btn" style="background-color:#dc3545; color:#fff; padding:5px 10px; border-radius:3px;" <?php echo ($dept['id'] == $teacher['department_id']) ? 'disabled' : ''; ?>>Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No departments found.</p>
            <?php endif; ?>
        </div>
        </div>
        </div>
      </div>
    </div>
      </div>
    </div>

    <!-- Monitor Exam Section -->
    <div id="monitor-exam" class="action-section">
        <div class="section">
            <div class="section-header">
                <h2>Live Exam Monitor</h2>
            </div>
            
            <div class="filter-form">
                <div class="filter-group">
                    <label for="monitor_exam_id">Select Exam to Monitor:</label>
                    <select id="monitor_exam_id" onchange="startMonitoring(this.value)">
                        <option value="">-- Select Active Exam --</option>
                        <?php foreach ($filter_exams as $exam): ?>
                            <option value="<?php echo $exam['id']; ?>"><?php echo htmlspecialchars($exam['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <span id="last-updated" style="font-size: 0.9em; color: #666; margin-left: 10px;"></span>
                </div>
            </div>

            <table id="monitor-table">
                <thead>
                    <tr>
                        <th>Student Name</th>
                        <th>ID</th>
                        <th>Status</th>
                        <th>Time Used</th>
                        <th>Progress</th>
                        <th>Correct / Total</th>
                        <th>Score</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="7" style="text-align:center;">Select an exam to start monitoring</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Function to show/hide sections based on button clicks
        function showSection(sectionId, clickedButton) {
            // Hide all sections
            const sections = document.querySelectorAll('.action-section');
            sections.forEach(section => {
                section.classList.remove('active');
            });
            
            // Remove active class from all buttons
            const buttons = document.querySelectorAll('.action-btn, .nav-btn');
            buttons.forEach(btn => {
                btn.classList.remove('active');
            });

            // Stop monitoring if leaving monitor section
            if (sectionId !== 'monitor-exam' && typeof stopMonitoring === 'function') {
                stopMonitoring();
            }
            
            // Show selected section
            const targetSection = document.getElementById(sectionId);
            if (targetSection) {
                targetSection.classList.add('active');
            }
            
            // Add active class to clicked button
            if (clickedButton) {
                clickedButton.classList.add('active');
            } else {
                const btn = document.querySelector(`.nav-btn[data-target="${sectionId}"]`) || document.querySelector(`.action-btn[onclick*="${sectionId}"]`);
                if (btn) {
                    btn.classList.add('active');
                }
            }
            
            // Scroll to top of section
            if (targetSection) {
                targetSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        let monitorInterval;

        function startMonitoring(examId) {
            stopMonitoring(); // Clear existing
            
            if (!examId) {
                document.querySelector('#monitor-table tbody').innerHTML = '<tr><td colspan="8" style="text-align:center;">Select an exam to start monitoring</td></tr>';
                document.getElementById('last-updated').textContent = '';
                return;
            }

            fetchProgress(examId); // Immediate fetch
            monitorInterval = setInterval(() => fetchProgress(examId), 5000); // Poll every 5s
        }

        function stopMonitoring() {
            if (monitorInterval) {
                clearInterval(monitorInterval);
                monitorInterval = null;
            }
        }

        function fetchProgress(examId) {
            fetch(`get_exam_progress.php?exam_id=${examId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        updateMonitorTable(data.data);
                        const now = new Date();
                        document.getElementById('last-updated').textContent = 'Last updated: ' + now.toLocaleTimeString();
                    } else {
                        console.error('Error fetching data:', data.message);
                    }
                })
                .catch(err => console.error('Fetch error:', err));
        }

        function updateMonitorTable(students) {
            const tbody = document.querySelector('#monitor-table tbody');
            tbody.innerHTML = '';

            if (students.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;">No students found in your department</td></tr>';
                return;
            }

            students.forEach(student => {
                const tr = document.createElement('tr');
                
                // Status Color
                let statusColor = '#6c757d'; // gray
                if (student.status === 'In Progress') statusColor = '#007bff'; // blue
                if (student.status === 'Completed') statusColor = '#28a745'; // green

                // Progress Calculation
                const percent = Math.round((student.answered / student.total) * 100) || 0;
                
                // Correctness (Only meaningful if started)
                const correctness = student.correct_running !== undefined ? `${student.correct_running} / ${student.total}` : '-';

                // Terminate Button (Only active if In Progress)
                let actionHtml = '';
                if (student.status === 'In Progress') {
                    actionHtml = `<button class="btn" style="background-color: #dc3545; padding: 2px 8px; font-size: 12px;" onclick="terminateExam(${student.id}, ${document.getElementById('monitor_exam_id').value}, '${student.name}')">Terminate</button>`;
                } else if (student.status === 'Completed' || student.status === 'FAIL') { // 'FAIL' comes from terminated exams
                    actionHtml = `<button class="btn" style="background-color: #ffc107; color: #000; padding: 2px 8px; font-size: 12px;" onclick="restartExam(${student.id}, ${document.getElementById('monitor_exam_id').value}, '${student.name}')">Restart</button>`;
                }

                tr.innerHTML = `
                    <td>${student.name}</td>
                    <td>${student.student_reg_id}</td>
                    <td><span style="color: white; background-color: ${statusColor}; padding: 3px 8px; border-radius: 4px; font-size: 0.9em;">${student.status}</span></td>
                    <td>${student.duration || '-'}</td>
                    <td>
                        <div style="background-color: #e9ecef; border-radius: 4px; height: 20px; width: 100%; position: relative; overflow: hidden;">
                            <div style="background-color: ${statusColor}; width: ${percent}%; height: 100%; transition: width 0.5s;"></div>
                            <div style="position: absolute; top: 0; left: 0; width: 100%; text-align: center; font-size: 12px; line-height: 20px; color: #333; font-weight: bold;">
                                ${student.answered} / ${student.total}
                            </div>
                        </div>
                    </td>
                    <td>${correctness}</td>
                    <td>${student.score !== null ? student.score + '/' + student.total : '-'}</td>
                    <td>${actionHtml}</td>
                `;
                tbody.appendChild(tr);
            });
        }
        
        function terminateExam(studentId, examId, studentName) {
            if (confirm(`Are you sure you want to terminate the exam for ${studentName}? This will fail them immediately.`)) {
                fetch('terminate_exam.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: `student_id=${studentId}&exam_id=${examId}`
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        alert('Exam terminated.');
                        fetchProgress(examId); // Refresh table
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(err => console.error(err));
            }
        }

        function restartExam(studentId, examId, studentName) {
            const minutes = prompt(`Enter duration (in minutes) for ${studentName} to retake the exam:`, "30");
            if (minutes != null) {
                const minVal = parseInt(minutes);
                if (isNaN(minVal) || minVal <= 0) {
                    alert("Please enter a valid number of minutes.");
                    return;
                }

                fetch('restart_exam.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: `student_id=${studentId}&exam_id=${examId}&minutes=${minVal}`
                })
                .then(res => res.json())
                .then(data => {
                    if(data.success) {
                        alert('Exam restarted. The student can now log in and take the exam.');
                        fetchProgress(examId);
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(err => console.error(err));
            }
        }

        function printResultsPage() {
            const section = document.getElementById('view-results');
            if (!section) {
                window.print();
                return;
            }
            const printWindow = window.open('', '_blank');
            printWindow.document.write('<html><head><title>Student Results</title>');
            const styles = Array.from(document.querySelectorAll('style, link[rel="stylesheet"]')).map(el => el.outerHTML).join('');
            printWindow.document.write(styles);
            printWindow.document.write('</head><body>');
            printWindow.document.write(section.innerHTML);
            printWindow.document.write('</body></html>');
            printWindow.document.close();
            printWindow.focus();
            printWindow.print();
        }

        function initStudentsPagination() {
            const table = document.getElementById('students-table');
            const select = document.getElementById('students-per-page');
            if (!table || !select) return;
            const tbody = table.querySelector('tbody');
            const rows = Array.from(tbody.querySelectorAll('tr'));
            function applyLimit() {
                const val = parseInt(select.value, 10);
                const limit = isNaN(val) ? 0 : val;
                rows.forEach((row, index) => {
                    if (limit === 0) {
                        row.style.display = '';
                    } else {
                        row.style.display = index < limit ? '' : 'none';
                    }
                });
            }
            select.addEventListener('change', applyLimit);
            applyLimit();
        }

        document.addEventListener('DOMContentLoaded', function() {
            const createButton = document.querySelector('.nav-btn[data-target="create-exam"]') || document.querySelector('.action-btn.create-exam');
            if (createButton) {
                showSection('create-exam', createButton);
            }

            const questionsForm = document.getElementById('questionsForm');
            if (questionsForm && createButton) {
                setTimeout(() => {
                    showSection('create-exam', createButton);
                    questionsForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
            }

            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('filter_exam_id') || urlParams.get('filter_start_date') || urlParams.get('filter_end_date')) {
                const resultsButton = document.querySelector('.nav-btn[data-target="view-results"]') || document.querySelector('.action-btn.view-results');
                if (resultsButton) {
                    showSection('view-results', resultsButton);
                }
            }

            if (window.location.hash === '#view-results') {
                const resultsButton = document.querySelector('.nav-btn[data-target="view-results"]') || document.querySelector('.action-btn.view-results');
                if (resultsButton) {
                    showSection('view-results', resultsButton);
                }
            }

            initStudentsPagination();
        });
    </script>
</body>
</html>