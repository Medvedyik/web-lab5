<?php
header('Content-Type: text/html; charset=UTF-8');

$user = 'u82258';
$pass = '7574471';
$dbname = 'u82258';

if ($_SERVER['REQUEST_METHOD'] == 'GET') {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>Вход</title>
        <link rel="stylesheet" href="style.css">
    </head>
    <body>
    <div class="container">
        <h2>Вход для редактирования</h2>
        <form method="post">
            <div class="field">
                <label>Логин</label>
                <input type="text" name="login" required>
            </div>
            <div class="field">
                <label>Пароль</label>
                <input type="password" name="pass" required>
            </div>
            <button type="submit">Войти</button>
        </form>
        <p><a href="index.php">На главную</a></p>
    </div>
    </body>
    </html>
    <?php
} else {
    // POST – проверка логина/пароля
    $login = $_POST['login'] ?? '';
    $password = $_POST['pass'] ?? '';

    try {
        $pdo = new PDO("mysql:host=localhost;dbname=$dbname;charset=utf8", $user, $pass);
        $stmt = $pdo->prepare("SELECT id, password_hash FROM users_lab5 WHERE login = ?");
        $stmt->execute([$login]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($userRow && password_verify($password, $userRow['password_hash'])) {
            session_start();
            $_SESSION['user_id'] = $userRow['id'];
            $_SESSION['login'] = $login;
            header('Location: index.php');
            exit;
        } else {
            // Неверные данные
            echo '<div class="container"><p style="color:red;">Неверный логин или пароль.</p><a href="login.php">Попробовать снова</a></div>';
        }
    } catch (PDOException $e) {
        echo '<div class="container"><p style="color:red;">Ошибка БД. Попробуйте позже.</p></div>';
    }
}
