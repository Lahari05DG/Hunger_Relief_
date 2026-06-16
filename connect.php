<?php
$conn = mysqli_connect("localhost", "root", "1234", "hunger_relief");

$name = $_POST['name'];
$email = $_POST['email'];
$password = $_POST['password'];
$message = $_POST['message'];

$sql = "INSERT INTO users (name, email, password, message)
VALUES ('$name', '$email', '$password', '$message')";

if(mysqli_query($conn, $sql)){
    echo "<script>alert('Registered Successfully!'); window.location.href='index.html';</script>";
} else {
    echo "<script>alert('Error occurred!'); window.location.href='index.html';</script>";
}
?>