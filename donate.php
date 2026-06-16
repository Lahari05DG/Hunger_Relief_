<?php
$conn = mysqli_connect("localhost", "root", "1234", "hunger_relief");
$name = $_POST['name'];
$email = $_POST['email'];
$type = $_POST['type'];
$message = $_POST['message'];

$sql = "INSERT INTO donations (name, email, type, message)
VALUES ('$name', '$email', '$type', '$message')";

if(mysqli_query($conn, $sql)){
    echo "<script>alert('Donation Submitted Successfully!'); window.location.href='index.html';</script>";
} else {
    echo "<script>alert('Error! Try again'); window.location.href='index.html';</script>";
}
?>