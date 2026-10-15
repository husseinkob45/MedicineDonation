<?php
session_start();
include('db.php');

// Check if the user is an admin
if ($_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

$sql = "SELECT * FROM users";
$result = $conn->query($sql);

echo "<h1>Admin Dashboard</h1>";
echo "<h2>All Users</h2>";

echo "<table border='1'>
<tr>
    <th>User ID</th>
    <th>Username</th>
    <th>Email</th>
    <th>Role</th>
    <th>Phone</th>
</tr>";

while ($row = $result->fetch_assoc()) {
    echo "<tr>
            <td>{$row['user_id']}</td>
            <td>{$row['username']}</td>
            <td>{$row['email']}</td>
            <td>{$row['role']}</td>
            <td>{$row['phone']}</td>
          </tr>";
}
echo "</table>";
?>
