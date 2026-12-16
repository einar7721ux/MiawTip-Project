<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/includes/bootstrap.php';

function miawtip_user_by_id(int $id): ?array
{
    $statement = miawtip_database()->prepare('SELECT * FROM users WHERE id = ?');
    $statement->execute([$id]);
    $user = $statement->fetch();
    return $user === false ? null : $user;
}

function miawtip_create_account(array $payload): void
{
    $fullName = miawtip_required_text($payload, 'fullName', 'Nama lengkap', 2, 80);
    $username = miawtip_required_text($payload, 'username', 'Username', 3, 30);
    $email = strtolower(miawtip_required_text($payload, 'email', 'Email', 3, 254));
    $password = miawtip_required_text($payload, 'password', 'Kata sandi', 10, 128);
    $confirmation = miawtip_required_text(
        $payload,
        'passwordConfirmation',
        'Konfirmasi kata sandi',
        10,
        128
    );

    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
        miawtip_fail(400, 'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, atau garis bawah.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        miawtip_fail(400, 'Masukkan alamat email yang valid.');
    }
    if ($password !== $confirmation) {
        miawtip_fail(400, 'Konfirmasi kata sandi tidak cocok.');
    }

    $connection = miawtip_database();
    $statement = $connection->prepare(
        'INSERT INTO users (full_name, username, email, password_hash, created_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    $statement->execute([
        $fullName,
        $username,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        miawtip_now(),
    ]);
    $userId = (int) $connection->lastInsertId();
    miawtip_create_session($connection, $userId, false);
    $user = miawtip_user_by_id($userId);
    miawtip_json(201, ['user' => miawtip_safe_profile($user)]);
}

function miawtip_login(array $payload): void
{
    $email = strtolower(miawtip_required_text($payload, 'email', 'Email', 3, 254));
    $password = miawtip_required_text($payload, 'password', 'Kata sandi', 1, 128);
    $remember = $payload['remember'] ?? false;
    if (!is_bool($remember)) {
        miawtip_fail(400, 'Pilihan sesi login tidak valid.');
    }

    $statement = miawtip_database()->prepare('SELECT * FROM users WHERE email = ?');
    $statement->execute([$email]);
    $user = $statement->fetch();
    if ($user === false || !miawtip_password_matches($password, $user['password_hash'])) {
        miawtip_fail(401, 'Email atau kata sandi salah.');
    }

    if (miawtip_is_legacy_password($user['password_hash'])) {
        $upgradedHash = password_hash($password, PASSWORD_DEFAULT);
        $upgrade = miawtip_database()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upgrade->execute([$upgradedHash, $user['id']]);
        $user['password_hash'] = $upgradedHash;
    }

    miawtip_create_session(miawtip_database(), (int) $user['id'], $remember);
    miawtip_json(200, ['user' => miawtip_safe_profile($user)]);
}

function miawtip_update_profile(array $user, array $payload): void
{
    $fullName = miawtip_required_text($payload, 'fullName', 'Nama lengkap', 2, 80);
    $username = miawtip_required_text($payload, 'username', 'Username', 3, 30);
    $bio = miawtip_optional_text($payload, 'bio', 500);
    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
        miawtip_fail(400, 'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, atau garis bawah.');
    }

    $statement = miawtip_database()->prepare(
        'UPDATE users SET full_name = ?, username = ?, bio = ? WHERE id = ?'
    );
    $statement->execute([$fullName, $username, $bio, $user['id']]);
    miawtip_json(200, ['profile' => miawtip_safe_profile(miawtip_user_by_id((int) $user['id']))]);
}

function miawtip_change_password(array $user, array $payload): void
{
    $current = miawtip_required_text($payload, 'currentPassword', 'Kata sandi saat ini', 1, 128);
    $new = miawtip_required_text($payload, 'newPassword', 'Kata sandi baru', 10, 128);
    $confirmation = miawtip_required_text(
        $payload,
        'passwordConfirmation',
        'Konfirmasi kata sandi',
        10,
        128
    );
    if ($new !== $confirmation) {
        miawtip_fail(400, 'Konfirmasi kata sandi tidak cocok.');
    }
    if (!miawtip_password_matches($current, $user['password_hash'])) {
        miawtip_fail(400, 'Kata sandi saat ini salah.');
    }

    $connection = miawtip_database();
    $statement = $connection->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $statement->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
    $currentToken = miawtip_session_token();
    $delete = $connection->prepare(
        'DELETE FROM sessions WHERE user_id = ? AND token_hash != ?'
    );
    $delete->execute([$user['id'], hash('sha256', $currentToken)]);
    miawtip_json(200, ['ok' => true]);
}

function miawtip_update_settings(array $user, array $payload): void
{
    $notifications = $payload['notifications'] ?? null;
    if (!is_bool($notifications)) {
        miawtip_fail(400, 'Pilihan notifikasi tidak valid.');
    }
    $bank = miawtip_optional_text($payload, 'bank', 80);
    $accountName = miawtip_optional_text($payload, 'accountName', 80);
    $accountNumber = miawtip_optional_text($payload, 'accountNumber', 40);
    $goalAmount = miawtip_integer(
        $payload['goalAmount'] ?? null,
        0,
        1_000_000_000,
        'Target harus berupa angka antara Rp0 dan Rp1 miliar.'
    );
    $theme = $payload['theme'] ?? null;
    if (!is_string($theme) || !in_array($theme, ['ocean', 'sunset', 'mint', 'lavender'], true)) {
        miawtip_fail(400, 'Pilih tema profil yang tersedia.');
    }
    if ($accountNumber !== '' && !preg_match('/^[0-9 -]+$/', $accountNumber)) {
        miawtip_fail(400, 'Nomor rekening hanya boleh berisi angka dan tanda hubung.');
    }

    $statement = miawtip_database()->prepare(
        'UPDATE users SET notifications = ?, bank = ?, account_name = ?,
         account_number = ?, goal_amount = ?, profile_theme = ? WHERE id = ?'
    );
    $statement->execute([
        (int) $notifications,
        $bank,
        $accountName,
        $accountNumber,
        $goalAmount,
        $theme,
        $user['id'],
    ]);
    miawtip_json(200, ['settings' => miawtip_safe_settings(miawtip_user_by_id((int) $user['id']))]);
}

function miawtip_send_goals(array $user): void
{
    $statement = miawtip_database()->prepare(
        "SELECT support_goals.id, support_goals.title, support_goals.amount,
                support_goals.created_at, COALESCE(SUM(donations.amount), 0) AS received
         FROM support_goals
         LEFT JOIN donations ON donations.goal_id = support_goals.id
              AND donations.payment_status = 'confirmed_demo'
         WHERE support_goals.user_id = ?
         GROUP BY support_goals.id, support_goals.title, support_goals.amount,
                  support_goals.created_at
         ORDER BY support_goals.id"
    );
    $statement->execute([$user['id']]);
    $goals = array_map(static function (array $goal): array {
        $goal['id'] = (int) $goal['id'];
        $goal['amount'] = (int) $goal['amount'];
        $goal['received'] = (int) $goal['received'];
        return $goal;
    }, $statement->fetchAll());
    miawtip_json(200, ['goals' => $goals]);
}

function miawtip_goal_values(array $payload): array
{
    $title = miawtip_required_text($payload, 'title', 'Nama target', 2, 80);
    $amount = miawtip_integer(
        $payload['amount'] ?? null,
        1000,
        1_000_000_000,
        'Target harus antara Rp1.000 dan Rp1 miliar.'
    );
    return [$title, $amount];
}

function miawtip_create_goal(array $user, array $payload): void
{
    [$title, $amount] = miawtip_goal_values($payload);
    $connection = miawtip_database();
    $count = $connection->prepare('SELECT COUNT(*) FROM support_goals WHERE user_id = ?');
    $count->execute([$user['id']]);
    if ((int) $count->fetchColumn() >= 5) {
        miawtip_fail(400, 'Maksimal 5 target dukungan.');
    }
    $statement = $connection->prepare(
        'INSERT INTO support_goals (user_id, title, amount, created_at) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([$user['id'], $title, $amount, miawtip_now()]);
    miawtip_json(201, [
        'goal' => ['id' => (int) $connection->lastInsertId(), 'title' => $title, 'amount' => $amount],
    ]);
}

function miawtip_update_goal(array $user, int $goalId, array $payload): void
{
    [$title, $amount] = miawtip_goal_values($payload);
    $connection = miawtip_database();
    $statement = $connection->prepare(
        'UPDATE support_goals SET title = ?, amount = ? WHERE id = ? AND user_id = ?'
    );
    $statement->execute([$title, $amount, $goalId, $user['id']]);
    if ($statement->rowCount() === 0) {
        $exists = $connection->prepare(
            'SELECT 1 FROM support_goals WHERE id = ? AND user_id = ?'
        );
        $exists->execute([$goalId, $user['id']]);
        if (!$exists->fetchColumn()) {
            miawtip_fail(404, 'Target dukungan tidak ditemukan.');
        }
    }
    miawtip_json(200, ['goal' => ['id' => $goalId, 'title' => $title, 'amount' => $amount]]);
}

function miawtip_delete_goal(array $user, int $goalId): void
{
    $statement = miawtip_database()->prepare(
        'DELETE FROM support_goals WHERE id = ? AND user_id = ?'
    );
    $statement->execute([$goalId, $user['id']]);
    if ($statement->rowCount() === 0) {
        miawtip_fail(404, 'Target dukungan tidak ditemukan.');
    }
    miawtip_json(200, ['ok' => true]);
}

function miawtip_set_message_visibility(array $user, int $donationId, array $payload): void
{
    $visible = $payload['visible'] ?? null;
    if (!is_bool($visible)) {
        miawtip_fail(400, 'Pilihan visibilitas pesan tidak valid.');
    }
    $connection = miawtip_database();
    $statement = $connection->prepare(
        "UPDATE donations SET message_public = ?
         WHERE id = ? AND user_id = ? AND message != ''"
    );
    $statement->execute([(int) $visible, $donationId, $user['id']]);
    if ($statement->rowCount() === 0) {
        $exists = $connection->prepare(
            'SELECT message FROM donations WHERE id = ? AND user_id = ?'
        );
        $exists->execute([$donationId, $user['id']]);
        $message = $exists->fetchColumn();
        if ($message === false) {
            miawtip_fail(404, 'Donasi tidak ditemukan.');
        }
        if ($message === '') {
            miawtip_fail(400, 'Donasi ini tidak memiliki pesan.');
        }
    }
    miawtip_json(200, ['ok' => true, 'visible' => $visible]);
}

function miawtip_create_donation(array $user, array $payload, ?string $username = null): void
{
    $supporter = miawtip_required_text($payload, 'supporter', 'Nama supporter', 1, 80);
    $message = miawtip_optional_text($payload, 'message', 500);
    $amount = miawtip_integer(
        $payload['amount'] ?? null,
        1000,
        1_000_000_000,
        'Nominal donasi minimal Rp1.000.'
    );
    $payment = $payload['payment'] ?? null;
    if (!is_string($payment) || !in_array($payment, ['GoPay', 'DANA', 'QRIS'], true)) {
        miawtip_fail(400, 'Pilih metode pembayaran yang tersedia.');
    }

    $goalId = null;
    if ($username !== null && array_key_exists('goalId', $payload) && $payload['goalId'] !== null) {
        $goalId = miawtip_integer($payload['goalId'], 1, PHP_INT_MAX, 'Target dukungan tidak valid.');
    }
    $connection = miawtip_database();
    if ($username !== null) {
        $creatorQuery = $connection->prepare('SELECT id FROM users WHERE username = ?');
        $creatorQuery->execute([$username]);
        $creatorId = $creatorQuery->fetchColumn();
        if ($creatorId === false) {
            miawtip_fail(404, 'Profil kreator tidak ditemukan.');
        }
        $user = ['id' => (int) $creatorId];
        if ($goalId !== null) {
            $goalQuery = $connection->prepare(
                'SELECT 1 FROM support_goals WHERE id = ? AND user_id = ?'
            );
            $goalQuery->execute([$goalId, $user['id']]);
            if (!$goalQuery->fetchColumn()) {
                miawtip_fail(404, 'Target dukungan tidak ditemukan.');
            }
        }
    }

    $token = bin2hex(random_bytes(32));
    $statement = $connection->prepare(
        "INSERT INTO donations
          (user_id, supporter, amount, message, payment, payment_status,
           message_public, payment_token_hash, goal_id, created_at)
         VALUES (?, ?, ?, ?, ?, 'pending_payment', 1, ?, ?, ?)"
    );
    $statement->execute([
        $user['id'],
        $supporter,
        $amount,
        $message,
        $payment,
        hash('sha256', $token),
        $goalId,
        miawtip_now(),
    ]);
    miawtip_json(201, ['id' => (int) $connection->lastInsertId(), 'token' => $token]);
}

function miawtip_send_public_profile(string $username): void
{
    $connection = miawtip_database();
    $creatorQuery = $connection->prepare(
        'SELECT id, full_name, username, bio, goal_amount, profile_theme
         FROM users WHERE username = ?'
    );
    $creatorQuery->execute([$username]);
    $creator = $creatorQuery->fetch();
    if ($creator === false) {
        miawtip_fail(404, 'Profil kreator tidak ditemukan.');
    }
    $userId = (int) $creator['id'];

    $totalsQuery = $connection->prepare(
        "SELECT COUNT(*) AS count, COALESCE(SUM(amount), 0) AS total
         FROM donations WHERE user_id = ? AND payment_status = 'confirmed_demo'"
    );
    $totalsQuery->execute([$userId]);
    $totals = $totalsQuery->fetch();

    $messageQuery = $connection->prepare(
        "SELECT supporter, message, created_at FROM donations
         WHERE user_id = ? AND payment_status = 'confirmed_demo'
           AND message_public = 1 AND message != ''
         ORDER BY id DESC LIMIT 20"
    );
    $messageQuery->execute([$userId]);
    $messages = $messageQuery->fetchAll();

    $goalQuery = $connection->prepare(
        "SELECT support_goals.id, support_goals.title, support_goals.amount,
                COALESCE(SUM(donations.amount), 0) AS received
         FROM support_goals
         LEFT JOIN donations ON donations.goal_id = support_goals.id
              AND donations.payment_status = 'confirmed_demo'
         WHERE support_goals.user_id = ?
         GROUP BY support_goals.id, support_goals.title, support_goals.amount
         ORDER BY support_goals.id"
    );
    $goalQuery->execute([$userId]);
    $goals = array_map(static function (array $goal): array {
        $goal['id'] = (int) $goal['id'];
        $goal['amount'] = (int) $goal['amount'];
        $goal['received'] = (int) $goal['received'];
        return $goal;
    }, $goalQuery->fetchAll());

    $supporterQuery = $connection->prepare(
        "SELECT supporter, COUNT(*) AS donation_count, SUM(amount) AS total
         FROM donations
         WHERE user_id = ? AND payment_status = 'confirmed_demo'
         GROUP BY supporter"
    );
    $supporterQuery->execute([$userId]);
    $supporters = [];
    foreach ($supporterQuery->fetchAll() as $row) {
        $supporters[miawtip_normalize_name($row['supporter'])] = (int) $row['donation_count'];
    }

    $firstQuery = $connection->prepare(
        "SELECT supporter FROM donations
         WHERE user_id = ? AND payment_status = 'confirmed_demo'
         ORDER BY created_at, id LIMIT 1"
    );
    $firstQuery->execute([$userId]);
    $firstName = $firstQuery->fetchColumn();
    $firstName = $firstName === false ? '' : miawtip_normalize_name($firstName);

    $topQuery = $connection->prepare(
        "SELECT supporter FROM donations
         WHERE user_id = ? AND payment_status = 'confirmed_demo'
         GROUP BY supporter ORDER BY SUM(amount) DESC, supporter LIMIT 1"
    );
    $topQuery->execute([$userId]);
    $topName = $topQuery->fetchColumn();
    $topName = $topName === false ? '' : miawtip_normalize_name($topName);

    foreach ($messages as &$message) {
        $message['badges'] = miawtip_badges(
            $message['supporter'],
            $supporters[miawtip_normalize_name($message['supporter'])] ?? 0,
            $topName,
            $firstName
        );
    }
    unset($message);

    miawtip_json(200, [
        'profile' => [
            'fullName' => $creator['full_name'],
            'username' => $creator['username'],
            'bio' => $creator['bio'],
            'theme' => $creator['profile_theme'],
            'goalAmount' => (int) $creator['goal_amount'],
            'total' => (int) $totals['total'],
            'count' => (int) $totals['count'],
            'goals' => $goals,
            'messages' => $messages,
        ],
    ]);
}

function miawtip_send_public_donation(int $donationId, string $token): void
{
    if ($token === '' || strlen($token) > 128) {
        miawtip_fail(404, 'Detail pembayaran tidak ditemukan.');
    }
    $statement = miawtip_database()->prepare(
        'SELECT donations.id, donations.supporter, donations.amount,
                donations.payment, donations.payment_status,
                users.full_name AS creator_name, users.username AS creator_username
         FROM donations JOIN users ON users.id = donations.user_id
         WHERE donations.id = ? AND donations.payment_token_hash = ?'
    );
    $statement->execute([$donationId, hash('sha256', $token)]);
    $donation = $statement->fetch();
    if ($donation === false) {
        miawtip_fail(404, 'Detail pembayaran tidak ditemukan.');
    }
    $donation['id'] = (int) $donation['id'];
    $donation['amount'] = (int) $donation['amount'];
    miawtip_json(200, ['donation' => $donation]);
}

function miawtip_simulate_payment(int $donationId, array $payload): void
{
    $token = miawtip_required_text($payload, 'token', 'Token pembayaran', 20, 128);
    $connection = miawtip_database();
    $statement = $connection->prepare(
        "UPDATE donations SET payment_status = 'confirmed_demo', status = 'confirmed'
         WHERE id = ? AND payment_token_hash = ? AND payment_status = 'pending_payment'"
    );
    $statement->execute([$donationId, hash('sha256', $token)]);
    if ($statement->rowCount() === 0) {
        $exists = $connection->prepare(
            'SELECT payment_status FROM donations WHERE id = ? AND payment_token_hash = ?'
        );
        $exists->execute([$donationId, hash('sha256', $token)]);
        $status = $exists->fetchColumn();
        if ($status === false) {
            miawtip_fail(404, 'Detail pembayaran tidak ditemukan.');
        }
        if ($status !== 'confirmed_demo') {
            miawtip_fail(409, 'Pembayaran ini tidak dapat dikonfirmasi.');
        }
    }
    miawtip_json(200, ['ok' => true, 'paymentStatus' => 'confirmed_demo']);
}

function miawtip_confirm_donation(array $user, int $donationId): void
{
    $connection = miawtip_database();
    $statement = $connection->prepare(
        "UPDATE donations SET status = 'confirmed', payment_status = 'confirmed_demo'
         WHERE id = ? AND user_id = ? AND payment_status = 'pending_payment'"
    );
    $statement->execute([$donationId, $user['id']]);
    if ($statement->rowCount() === 0) {
        $exists = $connection->prepare(
            'SELECT 1 FROM donations WHERE id = ? AND user_id = ?'
        );
        $exists->execute([$donationId, $user['id']]);
        if (!$exists->fetchColumn()) {
            miawtip_fail(404, 'Donasi tidak ditemukan.');
        }
    }
    miawtip_json(200, ['ok' => true]);
}

function miawtip_send_donation(array $user, int $donationId): void
{
    $statement = miawtip_database()->prepare(
        'SELECT id, supporter, amount, message, payment, status, payment_status,
                message_public, created_at
         FROM donations WHERE id = ? AND user_id = ?'
    );
    $statement->execute([$donationId, $user['id']]);
    $donation = $statement->fetch();
    if ($donation === false) {
        miawtip_fail(404, 'Donasi tidak ditemukan.');
    }
    $donation['id'] = (int) $donation['id'];
    $donation['amount'] = (int) $donation['amount'];
    $donation['message_public'] = (int) $donation['message_public'];
    miawtip_json(200, ['donation' => $donation]);
}

function miawtip_send_donations(array $user): void
{
    $statement = miawtip_database()->prepare(
        'SELECT id, supporter, amount, message, payment, payment_status,
                message_public, created_at
         FROM donations WHERE user_id = ? ORDER BY id DESC LIMIT 200'
    );
    $statement->execute([$user['id']]);
    $donations = array_map(static function (array $donation): array {
        $donation['id'] = (int) $donation['id'];
        $donation['amount'] = (int) $donation['amount'];
        $donation['message_public'] = (int) $donation['message_public'];
        return $donation;
    }, $statement->fetchAll());
    miawtip_json(200, ['donations' => $donations]);
}

function miawtip_send_dashboard(array $user): void
{
    $connection = miawtip_database();
    $summaryQuery = $connection->prepare(
        "SELECT COUNT(*) AS count, COALESCE(SUM(amount), 0) AS total,
                COALESCE(AVG(amount), 0) AS average
         FROM donations WHERE user_id = ? AND payment_status = 'confirmed_demo'"
    );
    $summaryQuery->execute([$user['id']]);
    $summary = $summaryQuery->fetch();

    $topQuery = $connection->prepare(
        "SELECT supporter, SUM(amount) AS total, COUNT(*) AS donation_count
         FROM donations
         WHERE user_id = ? AND payment_status = 'confirmed_demo'
         GROUP BY supporter ORDER BY total DESC, supporter LIMIT 1"
    );
    $topQuery->execute([$user['id']]);
    $top = $topQuery->fetch();

    $firstQuery = $connection->prepare(
        "SELECT supporter FROM donations
         WHERE user_id = ? AND payment_status = 'confirmed_demo'
         ORDER BY created_at, id LIMIT 1"
    );
    $firstQuery->execute([$user['id']]);
    $first = $firstQuery->fetchColumn();
    $topResult = null;
    if ($top !== false) {
        $topResult = [
            'supporter' => $top['supporter'],
            'total' => (int) $top['total'],
            'donation_count' => (int) $top['donation_count'],
            'badges' => miawtip_badges(
                $top['supporter'],
                (int) $top['donation_count'],
                miawtip_normalize_name($top['supporter']),
                $first === false ? '' : miawtip_normalize_name($first)
            ),
        ];
    }

    $recentQuery = $connection->prepare(
        'SELECT id, supporter, message, payment, amount, payment_status,
                message_public, created_at
         FROM donations WHERE user_id = ? ORDER BY id DESC LIMIT 5'
    );
    $recentQuery->execute([$user['id']]);
    $recent = array_map(static function (array $donation): array {
        $donation['id'] = (int) $donation['id'];
        $donation['amount'] = (int) $donation['amount'];
        $donation['message_public'] = (int) $donation['message_public'];
        return $donation;
    }, $recentQuery->fetchAll());

    miawtip_json(200, [
        'summary' => [
            'count' => (int) $summary['count'],
            'total' => (int) $summary['total'],
            'average' => (int) round((float) $summary['average']),
            'top' => $topResult,
            'username' => $user['username'],
            'goalAmount' => (int) $user['goal_amount'],
        ],
        'recent' => $recent,
    ]);
}

function miawtip_route(string $method, string $route): void
{
    $payload = null;
    if (in_array($method, ['POST', 'PATCH'], true)) {
        miawtip_check_same_origin();
        $payload = miawtip_json_body();
    } elseif ($method === 'DELETE') {
        miawtip_check_same_origin();
    } elseif ($method === 'OPTIONS') {
        miawtip_check_same_origin();
        header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 600');
        http_response_code(204);
        exit;
    }

    if ($method === 'GET') {
        if ($route === 'me') {
            miawtip_json(200, ['user' => miawtip_safe_profile(miawtip_require_user())]);
        }
        if (preg_match('#^public/profiles/([A-Za-z0-9_]{3,30})$#', $route, $match)) {
            miawtip_send_public_profile($match[1]);
        }
        if (preg_match('#^public/donations/([0-9]+)$#', $route, $match)) {
            miawtip_send_public_donation((int) $match[1], (string) ($_GET['token'] ?? ''));
        }

        $user = miawtip_require_user();
        if ($route === 'profile') {
            miawtip_json(200, ['profile' => miawtip_safe_profile($user)]);
        }
        if ($route === 'settings') {
            miawtip_json(200, ['settings' => miawtip_safe_settings($user)]);
        }
        if ($route === 'goals') {
            miawtip_send_goals($user);
        }
        if ($route === 'dashboard') {
            miawtip_send_dashboard($user);
        }
        if ($route === 'donations') {
            miawtip_send_donations($user);
        }
        if (preg_match('#^donations/([0-9]+)$#', $route, $match)) {
            miawtip_send_donation($user, (int) $match[1]);
        }
    }

    if ($method === 'POST') {
        if ($route === 'register') {
            miawtip_create_account($payload);
        }
        if ($route === 'login') {
            miawtip_login($payload);
        }
        if ($route === 'donations') {
            miawtip_create_donation(miawtip_require_user(), $payload);
        }
        if ($route === 'goals') {
            miawtip_create_goal(miawtip_require_user(), $payload);
        }
        if (preg_match('#^public/profiles/([A-Za-z0-9_]{3,30})/donations$#', $route, $match)) {
            miawtip_create_donation([], $payload, $match[1]);
        }
        if (preg_match('#^public/donations/([0-9]+)/simulate-payment$#', $route, $match)) {
            miawtip_simulate_payment((int) $match[1], $payload);
        }
        if (preg_match('#^donations/([0-9]+)/confirm$#', $route, $match)) {
            miawtip_confirm_donation(miawtip_require_user(), (int) $match[1]);
        }
    }

    if ($method === 'PATCH') {
        $user = miawtip_require_user();
        if ($route === 'profile') {
            miawtip_update_profile($user, $payload);
        }
        if ($route === 'settings') {
            miawtip_update_settings($user, $payload);
        }
        if ($route === 'password') {
            miawtip_change_password($user, $payload);
        }
        if (preg_match('#^goals/([0-9]+)$#', $route, $match)) {
            miawtip_update_goal($user, (int) $match[1], $payload);
        }
        if (preg_match('#^donations/([0-9]+)/message-visibility$#', $route, $match)) {
            miawtip_set_message_visibility($user, (int) $match[1], $payload);
        }
    }

    if ($method === 'DELETE') {
        if ($route === 'session') {
            $token = miawtip_session_token();
            if ($token !== '') {
                $statement = miawtip_database()->prepare('DELETE FROM sessions WHERE token_hash = ?');
                $statement->execute([hash('sha256', $token)]);
            }
            miawtip_expire_session_cookie();
            miawtip_json(200, ['ok' => true]);
        }
        if (preg_match('#^goals/([0-9]+)$#', $route, $match)) {
            miawtip_delete_goal(miawtip_require_user(), (int) $match[1]);
        }
    }

    if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE', 'OPTIONS'], true)) {
        header('Allow: GET, POST, PATCH, DELETE, OPTIONS');
        miawtip_fail(405, 'Metode permintaan tidak diizinkan.');
    }
    miawtip_fail(404, 'Endpoint tidak ditemukan.');
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$route = trim((string) ($_GET['route'] ?? ''), '/');
try {
    miawtip_route($method, $route);
} catch (MiawTipRequestError $error) {
    miawtip_json($error->status, ['error' => $error->getMessage()]);
} catch (PDOException $error) {
    if ((string) $error->getCode() === '23000') {
        $message = $method === 'POST' && $route === 'register'
            ? 'Email atau username sudah digunakan.'
            : 'Username sudah digunakan.';
        miawtip_json(409, ['error' => $message]);
    }
    error_log('MiawTip API database error: ' . $error->getMessage());
    miawtip_json(500, ['error' => 'Terjadi kesalahan server. Coba lagi.']);
} catch (Throwable $error) {
    error_log('MiawTip API error: ' . $error->getMessage());
    miawtip_json(500, ['error' => 'Terjadi kesalahan server. Coba lagi.']);
}
