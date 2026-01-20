<?php
require_once 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_id = trim($_POST['student_id']);
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $department_id = intval($_POST['department_id']);
    
    // Validation
    if (empty($student_id) || empty($username) || empty($password) || empty($full_name) || $department_id <= 0) {
        $error = "All required fields must be filled";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long";
    } else {
        // Check if student_id already exists
        $check_student_id = "SELECT id FROM students WHERE student_id = '" . $conn->real_escape_string($student_id) . "'";
        $result_student_id = $conn->query($check_student_id);
        
        // Check if username already exists
        $check_username = "SELECT id FROM students WHERE username = '" . $conn->real_escape_string($username) . "'";
        $result_username = $conn->query($check_username);
        
        if ($result_student_id->num_rows > 0) {
            $error = "Student ID already exists. Please use a different Student ID.";
        } elseif ($result_username->num_rows > 0) {
            $error = "Username already exists. Please choose a different username.";
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Escape inputs
            $student_id_escaped = $conn->real_escape_string($student_id);
            $username_escaped = $conn->real_escape_string($username);
            $full_name_escaped = $conn->real_escape_string($full_name);
            $email_escaped = !empty($email) ? $conn->real_escape_string($email) : '';
            
            // Insert student
            $insert_query = "INSERT INTO students (student_id, username, password, full_name, email, department_id) 
                           VALUES ('$student_id_escaped', '$username_escaped', '$hashed_password', '$full_name_escaped', " . 
                           (!empty($email) ? "'$email_escaped'" : "NULL") . ", $department_id)";
            
            if ($conn->query($insert_query)) {
                $success = "Registration successful! You can now login.";
                // Clear form data
                $_POST = array();
            } else {
                $error = "Registration failed: " . $conn->error;
            }
        }
    }
}

// Get all departments for dropdown
$departments_query = "SELECT * FROM departments ORDER BY name";
$departments_result = $conn->query($departments_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration - Offline Exam System</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .register-container {
            background-color: white;
            padding: 40px;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 500px;
        }
        h2 {
            text-align: center;
            margin-bottom: 30px;
            color: #333;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
        }
        label .required {
            color: #dc3545;
        }
        input[type="text"], 
        input[type="email"], 
        input[type="password"],
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 14px;
        }
        input[type="text"]:focus, 
        input[type="email"]:focus, 
        input[type="password"]:focus,
        select:focus {
            outline: none;
            border-color: #28a745;
            box-shadow: 0 0 0 2px rgba(40, 167, 69, 0.25);
        }
        button {
            width: 100%;
            padding: 12px;
            background-color: #28a745;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 10px;
            transition: background-color 0.3s;
        }
        button:hover {
            background-color: #1e7e34;
        }
        .error {
            background-color: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        .success {
            background-color: #d4edda;
            color: #155724;
            padding: 12px;
            border-radius: 4px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
        }
        .back-link {
            text-align: center;
            margin-top: 20px;
        }
        .back-link a {
            color: #28a745;
            text-decoration: none;
            margin: 0 10px;
        }
        .back-link a:hover {
            text-decoration: underline;
        }
        .help-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <h2>👨‍🎓 Student Registration</h2>
        
        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
            <div class="back-link">
                <a href="student_login.php">Go to Login</a>
            </div>
        <?php else: ?>
        
        <form method="POST" id="registerForm">
            <div class="form-group">
                <label for="student_id">Student ID <span class="required">*</span></label>
                <input type="text" id="student_id" name="student_id" 
                       value="<?php echo isset($_POST['student_id']) ? htmlspecialchars($_POST['student_id']) : ''; ?>" 
                       required 
                       placeholder="e.g., STU001">
                <div class="help-text">Your unique student identification number</div>
            </div>
            
            <div class="form-group">
                <label for="username">Username <span class="required">*</span></label>
                <input type="text" id="username" name="username" 
                       value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>" 
                       required 
                       placeholder="Choose a username">
                <div class="help-text">This will be used to login</div>
            </div>
            
            <div class="form-group">
                <label for="password">Password <span class="required">*</span></label>
                <input type="password" id="password" name="password" required minlength="6">
                <div class="help-text">Must be at least 6 characters long</div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
            </div>
            
            <div class="form-group">
                <label for="full_name">Full Name <span class="required">*</span></label>
                <input type="text" id="full_name" name="full_name" 
                       value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>" 
                       required 
                       placeholder="Enter your full name">
            </div>
            
            <div class="form-group">
                <label for="email">Email (Optional)</label>
                <input type="email" id="email" name="email" 
                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" 
                       placeholder="your.email@example.com">
            </div>
            
            <div class="form-group">
                <label for="department_id">Department <span class="required">*</span></label>
                <select id="department_id" name="department_id" required>
                    <option value="">-- Select Department --</option>
                    <?php 
                    if ($departments_result && $departments_result->num_rows > 0):
                        while ($dept = $departments_result->fetch_assoc()): 
                            $selected = (isset($_POST['department_id']) && $_POST['department_id'] == $dept['id']) ? 'selected' : '';
                    ?>
                        <option value="<?php echo $dept['id']; ?>" <?php echo $selected; ?>>
                            <?php echo htmlspecialchars($dept['name']); ?>
                        </option>
                    <?php 
                        endwhile;
                    endif;
                    ?>
                </select>
            </div>
            
            <button type="submit">Register</button>
        </form>
        
        <div class="back-link">
            <a href="student_login.php">Already have an account? Login</a> | 
            <a href="index.php">Back to Home</a>
        </div>
        
        <?php endif; ?>
    </div>
    
    <script>
        // Password confirmation validation
        document.getElementById('registerForm')?.addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
        });
    </script>
</body>
</html>


