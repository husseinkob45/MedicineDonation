<?php
$host = getenv('MEDICINE_DB_HOST') ?: 'localhost';
$username = getenv('MEDICINE_DB_USER');
$password = getenv('MEDICINE_DB_PASSWORD');
$dbname = getenv('MEDICINE_DB_NAME');
if ($username === false || $password === false || $dbname === false) {
    throw new RuntimeException('Configure the MedicineDonation database environment variables.');
}
$conn = new mysqli($host, $username, $password, $dbname);
