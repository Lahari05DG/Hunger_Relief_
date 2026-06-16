<?php
$conn = mysqli_connect("localhost", "root", "1234", "hunger_relief");
$email = $_POST['email'];
$password = $_POST['password'];

$sql = "SELECT * FROM users WHERE email='$email' AND password='$password'";
$result = mysqli_query($conn, $sql);

if(mysqli_num_rows($result) > 0){
    echo "<script>alert('Login Successful!'); window.location.href='index.html';</script>";
} else {
    echo "<script>alert('Invalid Email or Password!'); window.location.href='index.html';</script>";
}
?>