<?php
require_once 'config.php';

// Check if student is logged in
if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// Get student info
$student_query = "SELECT s.*, d.name as department_name FROM students s JOIN departments d ON s.department_id = d.id WHERE s.id = $student_id";
$student_result = $conn->query($student_query);
$student = $student_result->fetch_assoc();

// Get all active exams for student's department
$exams_query = "SELECT e.*, 
                COUNT(q.id) as question_count,
                (SELECT COUNT(*) FROM exam_results er WHERE er.exam_id = e.id AND er.student_id = $student_id) as has_taken
                FROM exams e 
                LEFT JOIN questions q ON e.id = q.exam_id 
                WHERE e.department_id = {$student['department_id']} AND e.is_active = 1
                GROUP BY e.id
                ORDER BY e.created_at DESC";
$exams_result = $conn->query($exams_query);

// Get student's exam results
$results_query = "SELECT er.*, e.title as exam_title 
                  FROM exam_results er 
                  JOIN exams e ON er.exam_id = e.id 
                  WHERE er.student_id = $student_id 
                  ORDER BY er.exam_date DESC";
$results_result = $conn->query($results_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Offline Exam System</title>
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
        .section {
            margin-bottom: 30px;
        }
        .section h2 {
            color: #333;
            margin-bottom: 15px;
        }
        .exam-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .exam-card {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 20px;
            background-color: #f8f9fa;
            transition: box-shadow 0.3s;
        }
        .exam-card:hover {
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .exam-card h3 {
            margin-top: 0;
            color: #007bff;
        }
        .exam-info {
            margin: 10px 0;
            color: #666;
            font-size: 14px;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
            margin-top: 10px;
        }
        .btn-primary {
            background-color: #007bff;
            color: white;
        }
        .btn-primary:hover {
            background-color: #0056b3;
        }
        .btn-success {
            background-color: #28a745;
            color: white;
        }
        .btn-success:hover {
            background-color: #1e7e34;
        }
        .btn-secondary {
            background-color: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background-color: #545b62;
        }
        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: bold;
            margin-left: 10px;
        }
        .badge-success {
            background-color: #28a745;
            color: white;
        }
        .badge-warning {
            background-color: #ffc107;
            color: #333;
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
        .no-exams {
            text-align: center;
            padding: 40px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>Student Dashboard</h1>
                <p>Welcome, <?php echo $student['full_name']; ?> (<?php echo $student['student_id']; ?>) | Department: <?php echo $student['department_name']; ?></p>
            </div>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>

        <div class="section">
            <h2>Available Exams</h2>
            <?php if ($exams_result->num_rows > 0): ?>
                <div class="exam-grid">
                    <?php while ($exam = $exams_result->fetch_assoc()): ?>
                        <div class="exam-card">
                            <h3><?php echo htmlspecialchars($exam['title']); ?></h3>
                            <?php if ($exam['description']): ?>
                                <p><?php echo htmlspecialchars($exam['description']); ?></p>
                            <?php endif; ?>
                            <div class="exam-info">
                                <strong>Time Limit:</strong> <?php echo $exam['time_limit_minutes']; ?> minutes<br>
                                <strong>Questions:</strong> <?php echo $exam['question_count']; ?><br>
                                <strong>Created:</strong> <?php echo date('Y-m-d', strtotime($exam['created_at'])); ?>
                            </div>
                            <?php if ($exam['has_taken'] > 0): ?>
                                <span class="badge badge-success">Completed</span>
                                <a href="view_results.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-secondary">View Results</a>
                            <?php else: ?>
                                <a href="student_exam.php?exam_id=<?php echo $exam['id']; ?>" class="btn btn-primary">Take Exam</a>
                                <p style="color: #dc3545; font-size: 12px; margin-top: 5px;">⚠️ You must complete the exam before viewing results</p>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <div class="no-exams">
                    <p>No exams available for your department at this time.</p>
                    <p>Please check back later or contact your teacher.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="section">
            <h2>My Exam Results</h2>
            <?php if ($results_result->num_rows > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Exam Title</th>
                            <th>Score</th>
                            <th>Total Questions</th>
                            <th>Percentage</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($result = $results_result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($result['exam_title']); ?></td>
                                <td><?php echo $result['score']; ?></td>
                                <td><?php echo $result['total_questions']; ?></td>
                                <td><?php echo $result['percentage']; ?>%</td>
                                <td>
                                    <span style="color: <?php echo $result['status'] == 'PASS' ? 'green' : 'red'; ?>">
                                        <?php echo $result['status']; ?>
                                    </span>
                                </td>
                                <td><?php echo date('Y-m-d H:i', strtotime($result['exam_date'])); ?></td>
                                <td>
                                    <a href="view_results.php?exam_id=<?php echo $result['exam_id']; ?>" class="btn btn-success" style="padding: 5px 10px; font-size: 12px;">View Details</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="text-align: center; color: #666; padding: 20px;">No exam results yet. Take an exam to see your results here.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>

