<?php
$servername = "localhost";
$username = "brook"; // Change as needed
$password = "br00k123"; // Change as needed
$dbname = "offline";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Start session
session_start();

// Set timezone (adjust as needed)
date_default_timezone_set('Africa/Addis_Ababa');
?> 