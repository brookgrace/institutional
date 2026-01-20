<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offline Examination System</title>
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
        }
        .container {
            background-color: white;
            padding: 40px;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            text-align: center;
            max-width: 500px;
            width: 90%;
        }
        h1 {
            color: #333;
            margin-bottom: 10px;
            font-size: 28px;
        }
        .subtitle {
            color: #666;
            margin-bottom: 40px;
            font-size: 14px;
        }
        .login-options {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .login-btn {
            padding: 15px 30px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: block;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .teacher-btn {
            background-color: #007bff;
            color: white;
        }
        .teacher-btn:hover {
            background-color: #0056b3;
        }
        .student-btn {
            background-color: #28a745;
            color: white;
        }
        .student-btn:hover {
            background-color: #1e7e34;
        }
        .icon {
            font-size: 24px;
            margin-right: 10px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>📚 Offline Examination System</h1>
        <p class="subtitle">Digital Examination Platform</p>
        
        <div class="login-options">
            <a href="teacher_login.php" class="login-btn teacher-btn">
                <span class="icon">👨‍🏫</span>
                Teacher Login
            </a>
            <a href="student_login.php" class="login-btn student-btn">
                <span class="icon">👨‍🎓</span>
                Student Login
            </a>
            <a href="student_register.php" class="login-btn student-btn" style="background-color: #17a2b8; margin-top: 10px;">
                <span class="icon">📝</span>
                Student Registration
            </a>
        </div>
    </div>
</body>
</html>

