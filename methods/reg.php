<?php
include('db.php');  // Include the database connection

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Sanitize and assign POST values
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);  // Hash the password
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $role = mysqli_real_escape_string($conn, $_POST['role']);

    // Insert the new user into the users table
    $sql = "INSERT INTO users (username, email, password, phone, role) 
            VALUES ('$username', '$email', '$password', '$phone', '$role')";

    if ($conn->query($sql) === TRUE) {
        echo "Registration successful!";
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register</title>
    <link rel="stylesheet" type="text/css" href="../assets/css/register.css">



</head>
<body>

    <form method="POST" class="register-form">
        <label>Username:</label>
        <input type="text" name="username" required><br>

        <label>Email:</label>
        <input type="email" name="email" required><br>

        <label>Password:</label>
        <input type="password" name="password" required><br>

        <label>Phone:</label>
        <input type="text" name="phone"><br>

        <label>Role:</label>
        <select name="role">
            <option value="admin">Admin</option>
            <option value="pharmacist">Pharmacist</option>
            <option value="seeker">Seeker</option>
        </select><br>

        <button type="submit">Register</button>
    </form>

</body>
</html>

