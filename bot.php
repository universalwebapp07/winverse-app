<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

function debugLog($message) {
    $file = __DIR__ . '/debug.txt';
    if (file_exists($file) && filesize($file) > 1000000) {
        file_put_contents($file, '');
    }
    file_put_contents($file, date('Y-m-d H:i:s') . " - " . $message . PHP_EOL, FILE_APPEND);
}

try {
    $raw = file_get_contents('php://input');
    debugLog($raw);
    $update = json_decode($raw, true);

    // Optional: set the same value as secret_token in setWebhook. Leave empty to skip.
    $webhookSecret = '';
    if ($webhookSecret !== '') {
        $hdr = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
        if (!hash_equals($webhookSecret, $hdr)) {
            http_response_code(403);
            exit;
        }
    }

 
    require_once __DIR__ . '/includes/config.php';

    $apiToken = "9127145773:AAFPNhOW_SW5hF9IhwR37tFpdAD9J9HFgoI";
    $apiUrl = "https://api.telegram.org/bot$apiToken/";

    $host = 'sql305.infinityfree.com';
    $dbName = 'if0_43614771_winverse';
    $dbUser = "if0_43614771";
    $dbPass = "ys0tBpk0BoCsIe";

    $pdo = new PDO("mysql:host=$host;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);



    if (isset($update['callback_query'])) {

        $cb = $update['callback_query'];
        $data = $cb['data'] ?? '';

        $cbChatId = (string)($cb['message']['chat']['id'] ?? $cb['from']['id'] ?? '');

        if ($cbChatId !== (string)ADMIN_CHAT_ID) {
            tgCall('answerCallbackQuery', [
                'callback_query_id' => $cb['id']
            ]);
            http_response_code(200);
            exit;
        }

        if (strpos($data, 'resolve_') === 0) {

            $ticketId = (int)substr($data, 8);

            $pdo->prepare("
                UPDATE support_tickets
                SET status = 'closed', updated_at = NOW()
                WHERE id = :id
            ")->execute([
                'id' => $ticketId
            ]);

            tgCall('answerCallbackQuery', [
                'callback_query_id' => $cb['id'],
                'text' => 'Ticket marked resolved ✅'
            ]);
        } else {
            tgCall('answerCallbackQuery', [
                'callback_query_id' => $cb['id']
            ]);
        }

        http_response_code(200);
        exit;
    }


  
    if (!empty($update['message'])) {

        $message = $update['message'];

        $chatId     = $message['chat']['id'];
        $fromChatId = (string)$chatId;

        $firstName  = $message['from']['first_name'] ?? '';
        $tgUsername = $message['from']['username'] ?? '';
        $text       = trim($message['text'] ?? '');


        if ($fromChatId === (string)ADMIN_CHAT_ID) {

            if ($text !== '' && isset($message['reply_to_message']['message_id'])) {

                $repliedTo = $message['reply_to_message']['message_id'];

                $ticketStmt = $pdo->prepare("
                    SELECT *
                    FROM support_tickets
                    WHERE admin_message_id = :mid
                    ORDER BY id DESC
                    LIMIT 1
                ");

                $ticketStmt->execute([
                    'mid' => $repliedTo
                ]);

                $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);

                // Fallback: admin replied to a forwarded user message ("ticket #N")
                if (!$ticket) {
                    $repliedText = $message['reply_to_message']['text'] ?? '';
                    if (preg_match('/ticket:?\s*#(\d+)/i', $repliedText, $tm)) {
                        $fb = $pdo->prepare("SELECT * FROM support_tickets WHERE id = :id LIMIT 1");
                        $fb->execute(['id' => (int)$tm[1]]);
                        $ticket = $fb->fetch(PDO::FETCH_ASSOC);
                    }
                }

                if ($ticket) {

                    $pdo->prepare("
                        UPDATE support_tickets
                        SET status = 'connected',
                            updated_at = NOW()
                        WHERE id = :id
                    ")->execute([
                        'id' => $ticket['id']
                    ]);


                    $pdo->prepare("
                        INSERT INTO assistant_messages
                        (
                            user_id,
                            ticket_id,
                            sender,
                            message,
                            msg_type,
                            delivered,
                            created_at
                        )
                        VALUES
                        (
                            :uid,
                            :tid,
                            'admin',
                            :msg,
                            'agent',
                            0,
                            NOW()
                        )
                    ")->execute([
                        'uid' => $ticket['user_id'],
                        'tid' => $ticket['id'],
                        'msg' => $text
                    ]);


   
                    $userStmt = $pdo->prepare("
                        SELECT chat_id
                        FROM users
                        WHERE id = :id
                    ");

                    $userStmt->execute([
                        'id' => $ticket['user_id']
                    ]);

                    $u = $userStmt->fetch(PDO::FETCH_ASSOC);

                    if ($u) {
                        tgSendMessage(
                            $u['chat_id'],
                            "🧑‍💻 <b>Support:</b> " . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
                        );
                    }
                }
            }

            http_response_code(200);
            exit;
        }



        if (($message['chat']['type'] ?? 'private') !== 'private') {
            http_response_code(200);
            exit;
        }

        if (preg_match('/^\/start(@\w+)?(\s|$)/', $text)) {

            $parts = preg_split('/\s+/', $text, 2);
            $payload = $parts[1] ?? '';

            $referrerId = null;

            if (preg_match('/^ref(\d+)$/', trim($payload), $m)) {
                $referrerId = (int)$m[1];
            }

            handleNewUser(
                $pdo,
                $apiUrl,
                $chatId,
                $firstName,
                $tgUsername,
                $referrerId
            );

            sendMessage(
                $apiUrl,
                $chatId,
                "Hey $firstName, welcome to WinVerse!"
            );

            sendInlineButton(
                $apiUrl,
                $chatId
            );

            http_response_code(200);
            exit;
        }


        if ($text !== '') {


            $user = getOrCreateUserMerged(
                $pdo,
                $chatId,
                $firstName,
                $tgUsername
            );

            $userId = (int)$user['id'];


            $pdo->prepare("
                INSERT INTO assistant_messages
                (
                    user_id,
                    sender,
                    message,
                    msg_type,
                    delivered,
                    created_at
                )
                VALUES
                (
                    :uid,
                    'user',
                    :msg,
                    'chat',
                    1,
                    NOW()
                )
            ")->execute([
                'uid' => $userId,
                'msg' => $text
            ]);


 
            $ticketStmt = $pdo->prepare("
                SELECT *
                FROM support_tickets
                WHERE user_id = :uid
                AND status IN
                (
                    'awaiting_issue',
                    'open',
                    'connected'
                )
                ORDER BY id DESC
                LIMIT 1
            ");

            $ticketStmt->execute([
                'uid' => $userId
            ]);

            $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);


            if ($ticket && $ticket['status'] === 'connected') {

                $name = $user['username']
                    ?: ('user_' . $chatId);

                tgSendMessage(
                    ADMIN_CHAT_ID,
                    "💬 <b>" .
                    htmlspecialchars($name) .
                    "</b> (ticket #" .
                    $ticket['id'] .
                    "):\n" .
                    htmlspecialchars($text)
                );

                tgSendMessage(
                    $chatId,
                    "✅ Sent to our agent. They'll reply here shortly."
                );

                http_response_code(200);
                exit;
            }


            if ($ticket && $ticket['status'] === 'awaiting_issue') {

                $pdo->prepare("
                    UPDATE support_tickets
                    SET
                        status = 'open',
                        issue_text = :t,
                        updated_at = NOW()
                    WHERE id = :id
                ")->execute([
                    't' => $text,
                    'id' => $ticket['id']
                ]);


                $msgId = tgNotifyAdminNewTicket(
                    $user,
                    $text,
                    (int)$ticket['id']
                );


                if ($msgId) {

                    $pdo->prepare("
                        UPDATE support_tickets
                        SET admin_message_id = :m
                        WHERE id = :id
                    ")->execute([
                        'm' => $msgId,
                        'id' => $ticket['id']
                    ]);
                }


                $reply =
                    "Got it! 👍 I've recorded your issue and sent it to our team 🧑‍💻";


                $pdo->prepare("
                    INSERT INTO assistant_messages
                    (
                        user_id,
                        ticket_id,
                        sender,
                        message,
                        msg_type,
                        delivered,
                        created_at
                    )
                    VALUES
                    (
                        :uid,
                        :tid,
                        'assistant',
                        :msg,
                        'chat',
                        1,
                        NOW()
                    )
                ")->execute([
                    'uid' => $userId,
                    'tid' => $ticket['id'],
                    'msg' => $reply
                ]);


                tgSendMessage(
                    $chatId,
                    $reply
                );

                http_response_code(200);
                exit;
            }


            $entry = null;

  
            if (function_exists('matchKeyword')) {
                $entry = matchKeyword($text);
            }


            $reply = null;


        
            if (
                $entry &&
                ($entry['type'] ?? null) === 'agent' &&
                $ticket &&
                $ticket['status'] === 'open'
            ) {

                $reply = "ℹ️ You already have an open ticket. Our team will reply here soon.";
            }

            elseif ($entry && ($entry['type'] ?? null) === 'agent') {

                $pdo->prepare("
                    INSERT INTO support_tickets
                    (
                        user_id,
                        status,
                        created_at,
                        updated_at
                    )
                    VALUES
                    (
                        :uid,
                        'awaiting_issue',
                        NOW(),
                        NOW()
                    )
                ")->execute([
                    'uid' => $userId
                ]);


                $reply = $entry['a'];
            }


       
            elseif (
                $entry &&
                ($entry['type'] ?? null) === 'balance_query'
            ) {

                $reply =
                    "🪙 Your current balance is " .
                    number_format((int)$user['balance']) .
                    " coins.";
            }


            elseif ($entry) {

                $reply = $entry['a'];
            }



            else {

                $reply = function_exists('fallbackReply')
                    ? fallbackReply()
                    : "Sorry, I didn't understand that. Type 'agent' to talk to support.";
            }


            $pdo->prepare("
                INSERT INTO assistant_messages
                (
                    user_id,
                    sender,
                    message,
                    msg_type,
                    delivered,
                    created_at
                )
                VALUES
                (
                    :uid,
                    'assistant',
                    :msg,
                    'chat',
                    1,
                    NOW()
                )
            ")->execute([
                'uid' => $userId,
                'msg' => $reply
            ]);


  
            tgSendMessage(
                $chatId,
                $reply
            );
        }
    }

    http_response_code(200);

} catch (Throwable $e) {

    debugLog(
        "FATAL: " .
        $e->getMessage() .
        " | FILE: " .
        $e->getFile() .
        " | LINE: " .
        $e->getLine()
    );

    http_response_code(200);
}




function handleNewUser(
    $pdo,
    $apiUrl,
    $chatId,
    $firstName,
    $tgUsername,
    $referrerId
) {

    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE chat_id = :chatId
    ");

    $stmt->execute([
        'chatId' => $chatId
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);


    $realUsername =
        $tgUsername
        ?: $firstName
        ?: ('user_' . $chatId);


    if ($user) {

        $pdo->prepare("
            UPDATE users
            SET username = :username
            WHERE chat_id = :chatId
        ")->execute([
            'username' => $realUsername,
            'chatId' => $chatId
        ]);

        return;
    }


    $validReferrerId = null;


    if ($referrerId !== null) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE id = :id
        ");

        $stmt->execute([
            'id' => $referrerId
        ]);

        $referrer = $stmt->fetch(PDO::FETCH_ASSOC);


        if (
            $referrer &&
            (int)$referrer['chat_id'] !== (int)$chatId
        ) {

            $validReferrerId = $referrer['id'];
        }
    }


    $stmt = $pdo->prepare("
        INSERT INTO users
        (
            chat_id,
            username,
            balance,
            streak,
            referrer_id,
            tg_task,
            checkin_cycle_day
        )
        VALUES
        (
            :chatId,
            :username,
            0,
            0,
            :referrerId,
            0,
            0
        )
    ");


    $stmt->execute([
        'chatId'     => $chatId,
        'username'   => $realUsername,
        'referrerId' => $validReferrerId
    ]);


    if ($validReferrerId !== null) {

        $stmt = $pdo->prepare("
            UPDATE users
            SET balance = balance + 20
            WHERE id = :id
        ");

        $stmt->execute([
            'id' => $validReferrerId
        ]);


        $stmt = $pdo->prepare("
            SELECT chat_id
            FROM users
            WHERE id = :id
        ");

        $stmt->execute([
            'id' => $validReferrerId
        ]);

        $referrerChatId = $stmt->fetchColumn();


        if ($referrerChatId) {

            sendMessage(
                $apiUrl,
                $referrerChatId,
                "🎉 Someone joined using your referral link! You earned 20 coins."
            );
        }
    }
}


function sendMessage($apiUrl, $chatId, $text) {

    $data = [
        'chat_id' => $chatId,
        'text'    => $text
    ];

    sendRequest(
        $apiUrl,
        'sendMessage',
        $data
    );
}


function sendInlineButton($apiUrl, $chatId) {

    $data = [
        'chat_id' => $chatId,
        'text' => "Click Below to Start Earning",
        'reply_markup' => [
            'inline_keyboard' => [
                [
                    [
                        'text' => 'Start Earning Now',
                        'web_app' => [
                            'url' =>
                                'https://winverseapp.wuaze.com/index.php' 
                        ]
                    ]
                ]
            ]
        ]
    ];

    sendRequest(
        $apiUrl,
        'sendMessage',
        $data
    );
}


function sendRequest($apiUrl, $method, $data) {

    return sendRequestReturn(
        $apiUrl,
        $method,
        $data
    );
}




function getOrCreateUserMerged(
    $pdo,
    $chatId,
    $firstName = '',
    $tgUsername = ''
) {

    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE chat_id = :chat_id
        LIMIT 1
    ");

    $stmt->execute([
        'chat_id' => $chatId
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);


    if ($user) {

        $realUsername =
            $tgUsername
            ?: $firstName
            ?: $user['username']
            ?: ('user_' . $chatId);


        if (
            empty($user['username']) ||
            $user['username'] !== $realUsername
        ) {

            $pdo->prepare("
                UPDATE users
                SET username = :username
                WHERE id = :id
            ")->execute([
                'username' => $realUsername,
                'id' => $user['id']
            ]);

            $user['username'] = $realUsername;
        }


        return $user;
    }


    $realUsername =
        $tgUsername
        ?: $firstName
        ?: ('user_' . $chatId);


    $pdo->prepare("
        INSERT INTO users
        (
            chat_id,
            username,
            balance,
            streak,
            referrer_id,
            tg_task,
            checkin_cycle_day
        )
        VALUES
        (
            :chat_id,
            :username,
            0,
            0,
            NULL,
            0,
            0
        )
    ")->execute([
        'chat_id' => $chatId,
        'username' => $realUsername
    ]);


    $newId = $pdo->lastInsertId();


    $stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE id = :id
        LIMIT 1
    ");

    $stmt->execute([
        'id' => $newId
    ]);


    return $stmt->fetch(PDO::FETCH_ASSOC);
}




function tgCall($method, $data = []) {

    global $apiUrl;

    return sendRequestReturn(
        $apiUrl,
        $method,
        $data
    );
}


function tgSendMessage($chatId, $text) {

    global $apiUrl;

    return sendRequestReturn(
        $apiUrl,
        'sendMessage',
        [
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML'
        ]
    );
}


function sendRequestReturn(
    $apiUrl,
    $method,
    $data
) {

    $ch = curl_init(
        $apiUrl . $method
    );

    curl_setopt(
        $ch,
        CURLOPT_POST,
        true
    );

    curl_setopt(
        $ch,
        CURLOPT_POSTFIELDS,
        json_encode($data)
    );

    curl_setopt(
        $ch,
        CURLOPT_HTTPHEADER,
        [
            'Content-Type: application/json'
        ]
    );

    curl_setopt(
        $ch,
        CURLOPT_RETURNTRANSFER,
        true
    );

    curl_setopt(
        $ch,
        CURLOPT_TIMEOUT,
        8
    );


    $response = curl_exec($ch);

    if ($response === false) {
        debugLog("CURL ERROR ($method): " . curl_error($ch));
    }

    curl_close($ch);


    $decoded = json_decode(
        (string)$response,
        true
    );

    if (is_array($decoded) && empty($decoded['ok'])) {
        debugLog("TELEGRAM ERROR ($method): " . $response);
    }

    return $decoded;
}




function tgNotifyAdminNewTicket(
    $user,
    $issue,
    $ticketId
) {

    global $apiUrl;


    $name =
        $user['username']
        ?: ('user_' . $user['chat_id']);


    $name = htmlspecialchars(
        $name,
        ENT_QUOTES,
        'UTF-8'
    );


    $issueSafe = htmlspecialchars(
        $issue,
        ENT_QUOTES,
        'UTF-8'
    );


    $text =
        "🆘 <b>New Support Ticket</b>\n\n" .
        "🎫 Ticket: #" . $ticketId . "\n" .
        "👤 User: @" . $name . "\n" .
        "🆔 Chat ID: " . $user['chat_id'] . "\n\n" .
        "💬 <b>Issue:</b>\n" .
        $issueSafe;


    $data = [
        'chat_id' => ADMIN_CHAT_ID,
        'text' => $text,
        'parse_mode' => 'HTML',
        'reply_markup' => [
            'inline_keyboard' => [
                [
                    [
                        'text' => '✅ Mark Resolved',
                        'callback_data' => 'resolve_' . $ticketId
                    ]
                ]
            ]
        ]
    ];


    $result = sendRequestReturn(
        $apiUrl,
        'sendMessage',
        $data
    );


    return $result['result']['message_id'] ?? null;
}
