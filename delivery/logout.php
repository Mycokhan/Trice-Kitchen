<?php

session_start();

unset(
    $_SESSION["delivery_person_id"],
    $_SESSION["delivery_person_name"],
    $_SESSION["delivery_csrf"]
);

session_regenerate_id(true);

header("Location: login.php");
exit;