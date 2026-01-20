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

// Get current teacher info
$teacher_query = "SELECT t.*, d.name as department_name FROM teachers t JOIN departments d ON t.department_id = d.id WHERE t.id = $teacher_id";
$teacher_result = $conn->query($teacher_query);

if (!$teacher_result || $teacher_result->num_rows == 0) {
    session_destroy();
    header("Location: teacher_login.php");
    exit();
}

$current_teacher = $teacher_result->fetch_assoc();

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $department_id = intval($_POST['department_id']);
    
    // Validation
    if (empty($username) || empty($password) || empty($full_name) || $department_id <= 0) {
        $error = "All required fields must be filled";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long";
    } else {
        // Check if username already exists
        $check_username = "SELECT id FROM teachers WHERE username = '" . $conn->real_escape_string($username) . "'";
        $result_username = $conn->query($check_username);
        
        if ($result_username->num_rows > 0) {
            $error = "Username already exists. Please choose a different username.";
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Escape inputs
            $username_escaped = $conn->real_escape_string($username);
            $full_name_escaped = $conn->real_escape_string($full_name);
            $email_escaped = !empty($email) ? $conn->real_escape_string($email) : '';
            
            // Insert teacher
            $insert_query = "INSERT INTO teachers (username, password, full_name, email, department_id) 
                           VALUES ('$username_escaped', '$hashed_password', '$full_name_escaped', " . 
                           (!empty($email) ? "'$email_escaped'" : "NULL") . ", $department_id)";
            
            if ($conn->query($insert_query)) {
                $success = "Teacher registered successfully!";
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
    <title>Register Teacher - Offline Exam System</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f5f5f5;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background-color: white;
            padding: 30px;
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
        .back-btn {
            background-color: #6c757d;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
        }
        .back-btn:hover {
            background-color: #545b62;
        }
        h2 {
            color: #333;
            margin-bottom: 20px;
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
            border-color: #007bff;
            box-shadow: 0 0 0 2px rgba(0, 123, 255, 0.25);
        }
        button {
            width: 100%;
            padding: 12px;
            background-color: #007bff;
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
            background-color: #0056b3;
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
        .help-text {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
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
            <h2>👨‍🏫 Register New Teacher</h2>
            <a href="teacher_dashboard.php" class="back-btn">Back to Dashboard</a>
        </div>

        <div class="info-box">
            <strong>Current User:</strong> <?php echo htmlspecialchars($current_teacher['full_name']); ?> | 
            <strong>Department:</strong> <?php echo htmlspecialchars($current_teacher['department_name']); ?>
        </div>

        <?php if ($error): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <form method="POST" id="registerForm">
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
                       placeholder="Enter full name">
            </div>
            
            <div class="form-group">
                <label for="email">Email (Optional)</label>
                <input type="email" id="email" name="email" 
                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>" 
                       placeholder="teacher.email@example.com">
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
            
            <button type="submit">Register Teacher</button>
        </form>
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


