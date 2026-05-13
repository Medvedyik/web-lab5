<?php
header('Content-Type: text/html; charset=UTF-8');

// Параметры подключения к БД
$user = 'u82258';
$pass = '7574471';
$dbname = 'u82258';

// Список допустимых языков
$allowedLanguages = [
    'Pascal', 'C', 'C++', 'JavaScript', 'PHP', 'Python',
    'Java', 'Haskel', 'Clojure', 'Prolog', 'Scala', 'Go'
];

function h($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

// ------ Работа с сессией ------
$isLoggedIn = false;
$userId = null;
if (isset($_COOKIE[session_name()])) {
    session_start();
    if (!empty($_SESSION['user_id'])) {
        $isLoggedIn = true;
        $userId = $_SESSION['user_id'];
    }
}

$errors = [];

// ------ ОБРАБОТКА POST (отправка формы) ------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fio = trim($_POST['fio'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $birth_date = $_POST['birth_date'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $languages = $_POST['languages'] ?? [];
    $biography = trim($_POST['biography'] ?? '');
    $contract = isset($_POST['contract']) ? 1 : 0;

    // Валидация (регулярные выражения)
    if (empty($fio)) {
        $errors['fio'] = 'Заполните ФИО.';
    } elseif (strlen($fio) > 150) {
        $errors['fio'] = 'ФИО не должно превышать 150 символов.';
    } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $fio)) {
        $errors['fio'] = 'ФИО должно содержать только буквы, пробелы и дефисы.';
    }

    if (empty($phone)) {
        $errors['phone'] = 'Заполните телефон.';
    } elseif (!preg_match('/^[\d\s\(\)\+\-]+$/', $phone)) {
        $errors['phone'] = 'Телефон содержит недопустимые символы.';
    }

    if (empty($email)) {
        $errors['email'] = 'Заполните e-mail.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Некорректный e-mail.';
    }

    if (empty($birth_date)) {
        $errors['birth_date'] = 'Укажите дату рождения.';
    } else {
        $date = DateTime::createFromFormat('Y-m-d', $birth_date);
        if (!$date || $date->format('Y-m-d') !== $birth_date) {
            $errors['birth_date'] = 'Неверный формат даты (используйте ГГГГ-ММ-ДД).';
        } else {
            $today = new DateTime();
            if ($date > $today) {
                $errors['birth_date'] = 'Дата рождения не может быть в будущем.';
            }
        }
    }

    if (!in_array($gender, ['male', 'female'])) {
        $errors['gender'] = 'Выберите пол.';
    }

    if (empty($languages)) {
        $errors['languages'] = 'Выберите хотя бы один язык программирования.';
    } else {
        foreach ($languages as $lang) {
            if (!in_array($lang, $allowedLanguages)) {
                $errors['languages'] = 'Выбран недопустимый язык программирования.';
                break;
            }
        }
    }

    if (strlen($biography) > 500) {
        $errors['biography'] = 'Биография не должна превышать 500 символов.';
    }

    if (!$contract) {
        $errors['contract'] = 'Необходимо ознакомиться с контрактом.';
    }

    // Сохраняем значения полей в Cookies на год (для неавторизованных)
    $oneYear = time() + 365 * 24 * 60 * 60;
    setcookie('value_fio', $fio, $oneYear, '/');
    setcookie('value_phone', $phone, $oneYear, '/');
    setcookie('value_email', $email, $oneYear, '/');
    setcookie('value_birth_date', $birth_date, $oneYear, '/');
    setcookie('value_gender', $gender, $oneYear, '/');
    setcookie('value_languages', json_encode($languages), $oneYear, '/');
    setcookie('value_biography', $biography, $oneYear, '/');
    setcookie('value_contract', $contract, $oneYear, '/');

    // Если есть ошибки – сохраняем их в Cookies и редиректим
    if (!empty($errors)) {
        foreach (array_keys($errors) as $field) {
            setcookie("error_$field", '1', 0, '/');
        }
        header('Location: ' . $_SERVER['SCRIPT_NAME']);
        exit;
    }

    // --- Сохранение в БД (или обновление) ---
    try {
        $pdo = new PDO("mysql:host=localhost;dbname=$dbname;charset=utf8", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        if ($isLoggedIn) {
            // Авторизованный пользователь: обновляем его запись
            $stmt = $pdo->prepare("
                UPDATE applications_lab5 
                SET fio = :fio, phone = :phone, email = :email, birth_date = :birth_date,
                    gender = :gender, biography = :biography, contract_accepted = :contract,
                    updated_at = NOW()
                WHERE user_id = :user_id
            ");
            $stmt->execute([
                ':fio' => $fio,
                ':phone' => $phone,
                ':email' => $email,
                ':birth_date' => $birth_date,
                ':gender' => $gender,
                ':biography' => $biography,
                ':contract' => $contract,
                ':user_id' => $userId
            ]);
            $applicationId = $pdo->query("SELECT id FROM applications_lab5 WHERE user_id = $userId")->fetchColumn();

            // Обновляем языки: удаляем старые и вставляем новые
            $pdo->prepare("DELETE FROM application_languages_lab5 WHERE application_id = ?")->execute([$applicationId]);
        } else {
            // Неавторизованный: создаём пользователя и новую заявку
            // Генерация логина и пароля
            $login = 'user_' . bin2hex(random_bytes(5));   // например "user_a1b2c3d4e5"
            $plainPassword = substr(bin2hex(random_bytes(5)), 0, 10); // 10 символов
            $passwordHash = password_hash($plainPassword, PASSWORD_DEFAULT);

            // Вставляем пользователя
            $stmtUser = $pdo->prepare("INSERT INTO users_lab5 (login, password_hash) VALUES (?, ?)");
            $stmtUser->execute([$login, $passwordHash]);
            $userId = $pdo->lastInsertId();

            // Вставляем заявку
            $stmt = $pdo->prepare("
                INSERT INTO applications_lab5 (user_id, fio, phone, email, birth_date, gender, biography, contract_accepted)
                VALUES (:user_id, :fio, :phone, :email, :birth_date, :gender, :biography, :contract)
            ");
            $stmt->execute([
                ':user_id' => $userId,
                ':fio' => $fio,
                ':phone' => $phone,
                ':email' => $email,
                ':birth_date' => $birth_date,
                ':gender' => $gender,
                ':biography' => $biography,
                ':contract' => $contract
            ]);
            $applicationId = $pdo->lastInsertId();

            // Сохраняем логин и пароль в cookies для однократного отображения
            setcookie('generated_login', $login, time() + 30, '/');
            setcookie('generated_pass', $plainPassword, time() + 30, '/');
        }

        // Вставка языков
        $stmtLang = $pdo->prepare("
            INSERT INTO application_languages_lab5 (application_id, language_id)
            VALUES (:app_id, (SELECT id FROM programming_languages_lab5 WHERE name = :lang_name))
        ");
        foreach ($languages as $lang) {
            $stmtLang->execute([':app_id' => $applicationId, ':lang_name' => $lang]);
        }

        // Успех: устанавливаем cookie и удаляем error cookies
        setcookie('save', '1', time() + 30, '/');
        $errorFields = ['fio', 'phone', 'email', 'birth_date', 'gender', 'languages', 'biography', 'contract'];
        foreach ($errorFields as $field) {
            setcookie("error_$field", '', time() - 3600, '/');
        }
        header('Location: ' . $_SERVER['SCRIPT_NAME']);
        exit;
    } catch (PDOException $e) {
        setcookie('error_db', '1', 0, '/');
        header('Location: ' . $_SERVER['SCRIPT_NAME']);
        exit;
    }
}

// ------ ОБРАБОТКА GET (показ формы) ------
$messages = [];
$fieldErrors = [];
$fieldValues = [];

// Читаем cookie успешного сохранения
if (isset($_COOKIE['save'])) {
    $messages[] = 'Данные успешно сохранены!';
    setcookie('save', '', time() - 3600, '/');

    // Если есть сгенерированные логин/пароль – показываем их
    if (isset($_COOKIE['generated_login']) && isset($_COOKIE['generated_pass'])) {
        $login = strip_tags($_COOKIE['generated_login']);
        $pass = strip_tags($_COOKIE['generated_pass']);
        $messages[] = "Вы можете войти для изменения данных с логином <strong>$login</strong> и паролем <strong>$pass</strong>.";
        setcookie('generated_login', '', time() - 3600, '/');
        setcookie('generated_pass', '', time() - 3600, '/');
    }
}

// Читаем cookie ошибок и удаляем их
$errorFields = ['fio', 'phone', 'email', 'birth_date', 'gender', 'languages', 'biography', 'contract'];
foreach ($errorFields as $field) {
    if (isset($_COOKIE["error_$field"])) {
        $fieldErrors[$field] = true;
        setcookie("error_$field", '', time() - 3600, '/');
    }
}
if (isset($_COOKIE['error_db'])) {
    $messages[] = 'Ошибка базы данных, попробуйте позже.';
    setcookie('error_db', '', time() - 3600, '/');
}

// Если пользователь авторизован – загружаем его данные из БД
if ($isLoggedIn) {
    try {
        $pdo = new PDO("mysql:host=localhost;dbname=$dbname;charset=utf8", $user, $pass);
        $stmt = $pdo->prepare("
            SELECT fio, phone, email, birth_date, gender, biography, contract_accepted
            FROM applications_lab5 WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($data) {
            $fieldValues['fio'] = $data['fio'];
            $fieldValues['phone'] = $data['phone'];
            $fieldValues['email'] = $data['email'];
            $fieldValues['birth_date'] = $data['birth_date'];
            $fieldValues['gender'] = $data['gender'];
            $fieldValues['biography'] = $data['biography'];
            $fieldValues['contract'] = $data['contract_accepted'];

            // Загружаем языки
            $stmtLang = $pdo->prepare("
                SELECT pl.name FROM application_languages_lab5 al
                JOIN programming_languages_lab5 pl ON al.language_id = pl.id
                WHERE al.application_id = (SELECT id FROM applications_lab5 WHERE user_id = ?)
            ");
            $stmtLang->execute([$userId]);
            $languages = $stmtLang->fetchAll(PDO::FETCH_COLUMN);
            $fieldValues['languages'] = $languages;
        }
        $messages[] = "Вы вошли как " . h($_SESSION['login']);
    } catch (PDOException $e) {
        // Не удалось загрузить – используем cookie
    }
} else {
    // Неавторизованный: читаем сохранённые значения из cookies
    $valueFields = ['fio', 'phone', 'email', 'birth_date', 'gender', 'biography', 'contract'];
    foreach ($valueFields as $field) {
        $fieldValues[$field] = $_COOKIE["value_$field"] ?? '';
    }
    $fieldValues['languages'] = [];
    if (isset($_COOKIE['value_languages'])) {
        $decoded = json_decode($_COOKIE['value_languages'], true);
        if (is_array($decoded)) $fieldValues['languages'] = $decoded;
    }
    $fieldValues['contract'] = isset($fieldValues['contract']) ? (int)$fieldValues['contract'] : 0;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Анкета</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <h1>Форма для регистрации</h1>

    <?php if (!empty($messages)): ?>
        <div class="success"><?= h(implode('<br>', $messages)) ?></div>
    <?php endif; ?>

    <?php if ($isLoggedIn): ?>
        <div style="text-align: right; margin-bottom: 15px;">
            <a href="logout.php">Выйти</a>
        </div>
    <?php else: ?>
        <div style="text-align: right; margin-bottom: 15px;">
            <a href="login.php">Вход для редактирования</a>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <!-- Поля формы, такие же как в lab4, с проверкой fieldErrors и подстановкой fieldValues -->
        <div class="field">
            <label for="fio">ФИО *</label>
            <input type="text" id="fio" name="fio"
                   class="<?= isset($fieldErrors['fio']) ? 'error' : '' ?>"
                   value="<?= h($fieldValues['fio'] ?? '') ?>" required>
            <?php if (isset($fieldErrors['fio'])): ?>
                <span class="error-msg">ФИО обязательно и должно содержать только буквы, пробелы, дефисы (до 150 символов).</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="phone">Телефон *</label>
            <input type="tel" id="phone" name="phone"
                   class="<?= isset($fieldErrors['phone']) ? 'error' : '' ?>"
                   value="<?= h($fieldValues['phone'] ?? '') ?>" required>
            <?php if (isset($fieldErrors['phone'])): ?>
                <span class="error-msg">Телефон обязателен, допустимы цифры, пробелы, +, -, скобки.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="email">E-mail *</label>
            <input type="email" id="email" name="email"
                   class="<?= isset($fieldErrors['email']) ? 'error' : '' ?>"
                   value="<?= h($fieldValues['email'] ?? '') ?>" required>
            <?php if (isset($fieldErrors['email'])): ?>
                <span class="error-msg">Введите корректный e-mail.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="birth_date">Дата рождения *</label>
            <input type="date" id="birth_date" name="birth_date"
                   class="<?= isset($fieldErrors['birth_date']) ? 'error' : '' ?>"
                   value="<?= h($fieldValues['birth_date'] ?? '') ?>" required>
            <?php if (isset($fieldErrors['birth_date'])): ?>
                <span class="error-msg">Дата рождения обязательна и не может быть в будущем.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label>Пол *</label>
            <label><input type="radio" name="gender" value="male" <?= (($fieldValues['gender'] ?? '') === 'male') ? 'checked' : '' ?>> Мужской</label>
            <label><input type="radio" name="gender" value="female" <?= (($fieldValues['gender'] ?? '') === 'female') ? 'checked' : '' ?>> Женский</label>
            <?php if (isset($fieldErrors['gender'])): ?>
                <span class="error-msg">Выберите пол.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label>Любимые языки программирования *</label>
            <select name="languages[]" multiple size="6" class="<?= isset($fieldErrors['languages']) ? 'error' : '' ?>">
                <?php foreach ($allowedLanguages as $lang): ?>
                    <option value="<?= h($lang) ?>" <?= in_array($lang, $fieldValues['languages'] ?? []) ? 'selected' : '' ?>>
                        <?= h($lang) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($fieldErrors['languages'])): ?>
                <span class="error-msg">Выберите хотя бы один язык из списка.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="biography">Биография</label>
            <textarea id="biography" name="biography" rows="5"
                      class="<?= isset($fieldErrors['biography']) ? 'error' : '' ?>"><?= h($fieldValues['biography'] ?? '') ?></textarea>
            <?php if (isset($fieldErrors['biography'])): ?>
                <span class="error-msg">Биография не должна превышать 500 символов.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <label><input type="checkbox" name="contract" value="1" <?= (($fieldValues['contract'] ?? 0) == 1) ? 'checked' : '' ?>> Я ознакомлен с контрактом *</label>
            <?php if (isset($fieldErrors['contract'])): ?>
                <span class="error-msg">Необходимо подтвердить ознакомление с контрактом.</span>
            <?php endif; ?>
        </div>

        <div class="field">
            <button type="submit">Сохранить</button>
        </div>
    </form>
</div>
</body>
</html>
