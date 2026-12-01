<?php
session_start();

require_once "../config.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {
        $error = "Tafadhali jaza taarifa zote.";
    } else {

        try {
            $stmt = $conn->prepare("
                SELECT id, fullname, username, phone, password, status
                FROM delivery_personnel
                WHERE username = :username OR phone = :phone
                LIMIT 1
            ");

            $stmt->execute([
                "username" => $username,
                "phone" => $username
            ]);

            $person = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($person && password_verify($password, $person["password"])) {

                if ($person["status"] !== "active") {
                    $error = "Akaunti yako haijawezeshwa. Wasiliana na Admin.";
                } else {

                    session_regenerate_id(true);

                    $_SESSION["delivery_person_id"] = $person["id"];
                    $_SESSION["delivery_person_name"] = $person["fullname"];

                    header("Location: dashboard.php");
                    exit;
                }

            } else {
                $error = "Username au password si sahihi.";
            }

        } catch (PDOException $e) {
            $error = "Kuna tatizo kwenye mfumo. Jaribu tena.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="sw">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Delivery Login | Trice Kitchen</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            background: #101827;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            color: #fff;
        }

        .login-container {
            width: 100%;
            max-width: 420px;
            background: #1b2638;
            padding: 35px;
            border-radius: 14px;
            box-shadow: 0 10px 35px rgba(0,0,0,.35);
        }

        .logo {
            text-align: center;
            font-size: 27px;
            font-weight: bold;
            margin-bottom: 8px;
            color: #ff9f1c;
        }

        .subtitle {
            text-align: center;
            color: #aab6c8;
            margin-bottom: 28px;
            font-size: 14px;
        }

        h2 {
            text-align: center;
            margin-bottom: 22px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #394960;
            border-radius: 7px;
            background: #101827;
            color: white;
            margin-bottom: 18px;
            outline: none;
        }

        input:focus {
            border-color: #ff9f1c;
        }

        button {
            width: 100%;
            padding: 14px;
            background: #ff9f1c;
            color: #111;
            border: none;
            border-radius: 7px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #f08d00;
        }

        .error {
            background: #49252b;
            color: #ffb6bd;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .back {
            text-align: center;
            margin-top: 22px;
            font-size: 13px;
        }

        .back a {
            color: #ffb13b;
            text-decoration: none;
        }

        .back a:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body>

<div class="login-container">

    <div class="logo">🍽️ Trice Kitchen</div>

    <p class="subtitle">Delivery Personnel Portal</p>

    <h2>Delivery Login</h2>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label>Username au Phone Number</label>

        <input
            type="text"
            name="username"
            placeholder="Ingiza username au simu"
            value="<?= htmlspecialchars($_POST["username"] ?? "") ?>"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            placeholder="Ingiza password yako"
            required
        >

        <button type="submit">Login</button>

    </form>

    <div class="back">
        <a href="../index.php">← Rudi Trice Kitchen</a>
    </div>

</div>

</body>
</html>