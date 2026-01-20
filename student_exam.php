<?php
require_once 'config.php';

// Check if student is logged in
if (!isset($_SESSION['student_id'])) {
    header("Location: student_login.php");
    exit();
}

$student_id = $_SESSION['student_id'];
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;

if ($exam_id == 0) {
    header("Location: student_dashboard.php");
    exit();
}

// Get student info
$student_query = "SELECT s.*, d.name as department_name FROM students s JOIN departments d ON s.department_id = d.id WHERE s.id = $student_id";
$student_result = $conn->query($student_query);
$student = $student_result->fetch_assoc();

// Get exam details
$exam_query = "SELECT * FROM exams WHERE id = $exam_id AND department_id = {$student['department_id']} AND is_active = 1";
$exam_result = $conn->query($exam_query);
if ($exam_result->num_rows == 0) {
    header("Location: student_dashboard.php");
    exit();
}
$exam = $exam_result->fetch_assoc();

// Check if student has already taken this exam
$check_result_query = "SELECT id FROM exam_results WHERE student_id = $student_id AND exam_id = $exam_id";
$check_result = $conn->query($check_result_query);
if ($check_result->num_rows > 0) {
    header("Location: view_results.php?exam_id=$exam_id");
    exit();
}

// Get questions for this exam
$questions_query = "SELECT * FROM questions WHERE exam_id = $exam_id ORDER BY RAND()";
$questions_result = $conn->query($questions_query);
$questions = [];
while ($row = $questions_result->fetch_assoc()) {
    $questions[] = $row;
}

$total_questions = count($questions);
$time_limit_minutes = $exam['time_limit_minutes'];

// Check for custom time extension (Restarted exam)
$ext_sql = "SELECT extra_minutes FROM exam_extensions WHERE exam_id = $exam_id AND student_id = $student_id";
$ext_res = $conn->query($ext_sql);
if ($ext_res && $ext_res->num_rows > 0) {
    $time_limit_minutes = intval($ext_res->fetch_assoc()['extra_minutes']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam - <?php echo htmlspecialchars($exam['title']); ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            max-width: 900px;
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
        .header-left {
            flex: 1;
        }
        .timer {
            font-size: 20px;
            font-weight: bold;
            color: #dc3545;
            background-color: #fff;
            padding: 10px 20px;
            border-radius: 5px;
            border: 2px solid #dc3545;
            white-space: nowrap;
        }
        .timer.warning {
            color: #ffc107;
            border-color: #ffc107;
            animation: pulse 1s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }
        .question-container {
            margin-bottom: 20px;
        }
        .question-number {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 10px;
            color: #333;
        }
        .question-text {
            font-size: 16px;
            margin-bottom: 20px;
            line-height: 1.6;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 5px;
        }
        .options {
            margin-bottom: 20px;
        }
        .option {
            display: block;
            margin-bottom: 12px;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s;
            background-color: white;
        }
        .option:hover {
            background-color: #f8f9fa;
            border-color: #007bff;
        }
        .option input[type="radio"] {
            margin-right: 10px;
            cursor: pointer;
        }
        .option.selected {
            background-color: #e7f3ff;
            border-color: #007bff;
        }
        .navigation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-top: 20px;
            border-top: 1px solid #ddd;
        }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-primary {
            background-color: #007bff;
            color: white;
        }
        .btn-primary:hover {
            background-color: #0056b3;
        }
        .btn-secondary {
            background-color: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background-color: #545b62;
        }
        .btn-danger {
            background-color: #dc3545;
            color: white;
        }
        .btn-danger:hover {
            background-color: #c82333;
        }
        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        .question-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 4px;
        }
        .question-number-btn {
            width: 35px;
            height: 35px;
            border: 2px solid #ddd;
            background-color: white;
            cursor: pointer;
            border-radius: 4px;
            font-size: 14px;
            font-weight: bold;
            transition: all 0.3s;
        }
        .question-number-btn:hover {
            border-color: #007bff;
        }
        .question-number-btn.answered {
            background-color: #28a745;
            color: white;
            border-color: #28a745;
        }
        .question-number-btn.current {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
        }
        .progress-bar {
            width: 100%;
            height: 25px;
            background-color: #e9ecef;
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 20px;
        }
        .progress-fill {
            height: 100%;
            background-color: #28a745;
            transition: width 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
            font-weight: bold;
        }
        .student-info {
            background-color: #e7f3ff;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid #007bff;
        }
        .hidden {
            display: none;
        }
        .exam-title {
            font-size: 18px;
            font-weight: bold;
            color: #007bff;
            margin-bottom: 5px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="header-left">
                <div class="exam-title"><?php echo htmlspecialchars($exam['title']); ?></div>
                <p style="margin: 5px 0; color: #666;">Student: <?php echo htmlspecialchars($student['full_name']); ?> (<?php echo htmlspecialchars($student['student_id']); ?>)</p>
            </div>
            <div class="timer" id="timer">00:00:00</div>
        </div>

        <div class="student-info">
            <strong>Instructions:</strong> Select an answer by clicking on a radio button. Your answer will be automatically saved and the next question will be displayed. You have <?php echo $time_limit_minutes; ?> minutes to complete this exam. The exam will be automatically submitted when time runs out.
        </div>

    

        <div id="examContent">
            <?php if ($total_questions > 0): ?>
                <div class="question-container" id="questionContainer">
                    <div class="question-number">Question <span id="currentQuestionNumber">1</span> of <?php echo $total_questions; ?></div>
                    <div class="question-text" id="questionText"></div>
                    <div class="options" id="optionsContainer"></div>
                </div>

                <div class="navigation">
                    <button class="btn btn-secondary" id="prevBtn" onclick="previousQuestion()" disabled>Previous</button>
                    <div>
                        <span id="questionStatus">Question 1 of <?php echo $total_questions; ?></span>
                    </div>
                    <button class="btn btn-primary" id="nextBtn" onclick="nextQuestion()">Next</button>
                </div>

                <div style="text-align: center; margin-top: 20px;">
                    <button class="btn btn-danger" onclick="submitExam()">Submit Exam</button>
                </div>
                    <div class="progress-bar">
            <div class="progress-fill" id="progressFill">0%</div>
        </div>

        <div class="question-list" id="questionList"></div>
            <?php else: ?>
                <div style="text-align: center; padding: 40px;">
                    <h3>No questions available for this exam.</h3>
                    <p>Please contact your teacher.</p>
                    <a href="student_dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                </div>
            <?php endif; ?>
        </div>

        <div id="resultContent" class="hidden" style="text-align: center; padding: 40px;">
            <h2 id="resultTitle"></h2>
            <p id="resultMessage"></p>
            <p id="resultScore" style="font-size: 18px; font-weight: bold;"></p>
            <a href="student_dashboard.php" class="btn btn-primary" style="margin-top: 20px;">Back to Dashboard</a>
        </div>
    </div>

    <script>
        let questions = <?php echo json_encode($questions); ?>;
        let currentQuestionIndex = 0;
        let answers = {};
        let examId = <?php echo $exam_id; ?>;
        let startTime = Date.now();
        let totalTime = <?php echo $time_limit_minutes; ?> * 60 * 1000; // Convert to milliseconds
        let timerInterval;
        let examSubmitted = false;

        function initializeExam() {
            if (questions.length === 0) return;
            
            displayQuestion(0);
            updateQuestionList();
            startTimer();
            displayQuestion(0);
            updateQuestionList();
            startTimer();
            resetInactivityTimer();
            recordStartTime();
        }

        function recordStartTime() {
            fetch('start_exam.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `exam_id=${examId}`
            }).catch(e => console.error(e));
        }

        let inactivityTimer;
        
        function resetInactivityTimer() {
            clearTimeout(inactivityTimer);
            // 60 seconds (60000ms) inactivity auto-jump
            // Only if exam is not submitted
            if (!examSubmitted) {
                inactivityTimer = setTimeout(() => {
                   // Auto-jump logic
                   if (currentQuestionIndex < questions.length - 1) {
                       nextQuestion();
                   }
                }, 60000);
            }
        }

        // Bind events to reset timer
        document.body.addEventListener('mousemove', resetInactivityTimer);
        document.body.addEventListener('keypress', resetInactivityTimer);
        document.body.addEventListener('click', resetInactivityTimer);

        function displayQuestion(index) {
            if (index < 0 || index >= questions.length) return;
            
            currentQuestionIndex = index;
            const question = questions[index];
            
            document.getElementById('currentQuestionNumber').textContent = index + 1;
            document.getElementById('questionText').textContent = question.question_text;
            document.getElementById('questionStatus').textContent = `Question ${index + 1} of ${questions.length}`;
            
            // Update navigation buttons
            document.getElementById('prevBtn').disabled = (index === 0);
            document.getElementById('nextBtn').disabled = (index === questions.length - 1);
            
            const optionsContainer = document.getElementById('optionsContainer');
            optionsContainer.innerHTML = '';
            
            const options = ['A', 'B', 'C', 'D'];
            const optionTexts = [question.option_a, question.option_b, question.option_c, question.option_d];
            
            options.forEach((option, i) => {
                const label = document.createElement('label');
                label.className = 'option';
                if (answers[question.id] === option) {
                    label.classList.add('selected');
                }
                
                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = 'answer';
                radio.value = option;
                radio.checked = (answers[question.id] === option);
                radio.onchange = function() {
                    submitAnswer(option);
                };
                
                label.appendChild(radio);
                label.appendChild(document.createTextNode(`${option}. ${optionTexts[i]}`));
                optionsContainer.appendChild(label);
            });
            
            updateQuestionList();
            updateProgressBar();
        }

        function submitAnswer(answer) {
            if (examSubmitted) return;
            
            const questionId = questions[currentQuestionIndex].id;
            answers[questionId] = answer;
            
            // Update UI
            const options = document.querySelectorAll('.option');
            options.forEach(opt => {
                opt.classList.remove('selected');
                if (opt.querySelector('input[type="radio"]').value === answer) {
                    opt.classList.add('selected');
                }
            });
            
            // Auto-submit to server
            submitAnswerToServer(questionId, answer);
            
            // Auto-move to next question after a short delay
            setTimeout(() => {
                if (currentQuestionIndex < questions.length - 1) {
                    nextQuestion();
                }
            }, 500);
        }

        function submitAnswerToServer(questionId, answer) {
            fetch('submit_answer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `question_id=${questionId}&answer=${answer}&exam_id=${examId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    console.log('Answer submitted:', data);
                } else {
                    console.error('Error:', data.message);
                    if (data.message.includes('terminated') || data.message.includes('already submitted')) {
                        alert('Your exam has been terminated by the instructor.');
                        window.location.href = 'student_dashboard.php';
                    }
                }
            })
            .catch(error => {
                console.error('Error submitting answer:', error);
            });
        }

        function nextQuestion() {
            if (currentQuestionIndex < questions.length - 1) {
                displayQuestion(currentQuestionIndex + 1);
                resetInactivityTimer(); // Explicit reset on navigation
            }
        }

        function previousQuestion() {
            if (currentQuestionIndex > 0) {
                displayQuestion(currentQuestionIndex - 1);
            }
        }

        function goToQuestion(index) {
            displayQuestion(index);
        }

        function updateQuestionList() {
            const questionList = document.getElementById('questionList');
            questionList.innerHTML = '';
            
            questions.forEach((question, index) => {
                const btn = document.createElement('button');
                btn.className = 'question-number-btn';
                btn.textContent = index + 1;
                btn.onclick = () => goToQuestion(index);
                
                if (answers[question.id]) {
                    btn.classList.add('answered');
                }
                if (index === currentQuestionIndex) {
                    btn.classList.add('current');
                }
                
                questionList.appendChild(btn);
            });
        }

        function updateProgressBar() {
            const answered = Object.keys(answers).length;
            const progress = (answered / questions.length) * 100;
            const progressFill = document.getElementById('progressFill');
            progressFill.style.width = progress + '%';
            progressFill.textContent = Math.round(progress) + '%';
        }

        function startTimer() {
            timerInterval = setInterval(() => {
                const elapsed = Date.now() - startTime;
                const remaining = Math.max(0, totalTime - elapsed);
                
                const hours = Math.floor(remaining / 3600000);
                const minutes = Math.floor((remaining % 3600000) / 60000);
                const seconds = Math.floor((remaining % 60000) / 1000);
                
                const timerElement = document.getElementById('timer');
                timerElement.textContent = 
                    `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                
                // Add warning class when less than 5 minutes remaining
                if (remaining < 5 * 60 * 1000) {
                    timerElement.classList.add('warning');
                }
                
                if (remaining <= 0) {
                    clearInterval(timerInterval);
                    submitExam();
                }
            }, 1000);
        }

        function submitExam() {
            if (examSubmitted) return;
            examSubmitted = true;
            
            clearInterval(timerInterval);
            
            // Calculate score
            let score = 0;
            questions.forEach(question => {
                if (answers[question.id] === question.correct_answer) {
                    score++;
                }
            });
            
            const percentage = Math.round((score / questions.length) * 100);
            const status = percentage >= 50 ? 'PASS' : 'FAIL';
            const timeTaken = Math.floor((Date.now() - startTime) / 1000);
            
            // Submit final results to server
            submitFinalResults(score, percentage, status, timeTaken);
            
            // Show results
            showResults(score, percentage, status);
        }

        function submitFinalResults(score, percentage, status, timeTaken) {
            fetch('submit_final_results.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `exam_id=${examId}&score=${score}&total_questions=${questions.length}&percentage=${percentage}&status=${status}&time_taken=${timeTaken}`
            })
            .then(response => response.json())
            .then(data => {
                console.log('Final results submitted:', data);
            })
            .catch(error => {
                console.error('Error submitting final results:', error);
            });
        }

        function showResults(score, percentage, status) {
            document.getElementById('examContent').classList.add('hidden');
            document.getElementById('resultContent').classList.remove('hidden');
            
            const title = document.getElementById('resultTitle');
            const message = document.getElementById('resultMessage');
            const scoreElement = document.getElementById('resultScore');
            
            if (status === 'PASS') {
                title.textContent = '🎉 Congratulations!';
                title.style.color = 'green';
                message.textContent = 'You have successfully passed the exam!';
            } else {
                title.textContent = '😞 Better luck next time!';
                title.style.color = 'red';
                message.textContent = 'You did not pass the exam this time.';
            }
            
            scoreElement.textContent = `Your Score: ${score}/${questions.length} (${percentage}%)`;
        }

        // Initialize exam when page loads
        window.onload = function() {
            if (questions.length > 0) {
                initializeExam();
            }
        };

        // Prevent accidental page refresh
        window.onbeforeunload = function(e) {
            if (!examSubmitted && Object.keys(answers).length > 0) {
                e.preventDefault();
                e.returnValue = 'You have unsaved answers. Are you sure you want to leave?';
                return e.returnValue;
            }
        };
    </script>
</body>
</html>
