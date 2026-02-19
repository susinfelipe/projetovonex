<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/RestaurantVotingService.php';

$database = new Database(__DIR__ . '/../data/app.json');
$service = new RestaurantVotingService($database);

$today = $service->currentVoteDate();
$message = null;
$error = null;

$dayNames = [
    1 => 'Segunda-feira',
    2 => 'Terça-feira',
    3 => 'Quarta-feira',
    4 => 'Quinta-feira',
    5 => 'Sexta-feira',
    6 => 'Sábado',
    7 => 'Domingo',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'vote') {
            $professionalName = (string) ($_POST['professional_name'] ?? '');
            $restaurantId = (int) ($_POST['restaurant_id'] ?? 0);
            $currentTime = (new DateTimeImmutable('now'))->format('H:i:s');
            $voteMoment = new DateTimeImmutable($today . ' ' . $currentTime);

            $service->registerVote($professionalName, $restaurantId, $voteMoment);
            $message = 'Voto registrado com sucesso.';
        } elseif ($action === 'close_voting') {
            $winner = $service->closeVoting($today);
            if ($winner === null) {
                $error = 'Não foi possivel fechar: nenhum restaurante elegivel recebeu votos hoje.';
            } else {
                $message = 'Votacão fechada. Restaurante escolhido: ' . $winner['restaurant_name'] . '.';
            }
        } elseif ($action === 'advance_day') {
            $today = $service->advanceVotingDay();
            $message = 'Dia avançado para ' . $today . '.';
        } elseif ($action === 'reset_simulation') {
            $today = $service->resetSimulation();
            $message = 'Simulação resetada. Semana reiniciada em segunda-feira: ' . $today . '.';
        }
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}

$todayDayOfWeek = (int) (new DateTimeImmutable($today))->format('N');
$todayLabel = $dayNames[$todayDayOfWeek] ?? 'Dia';
$restaurants = $service->listRestaurants();
$votes = $service->todayVotes($today);
$winner = $service->getPartialWinner($today);
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Votacão de Restaurante</title>
    <style>
        :root {
            --bg: #f2f3f7;
            --surface: #ffffff;
            --accent: #0f766e;
            --accent-strong: #115e59;
            --text: #0f172a;
            --danger: #b91c1c;
        }
        body {
            font-family: "Segoe UI", Tahoma, sans-serif;
            background: linear-gradient(160deg, #f8fafc 0%, #e2e8f0 100%);
            margin: 0;
            color: var(--text);
        }
        .wrapper {
            max-width: 800px;
            margin: 24px auto;
            padding: 16px;
        }
        .card {
            background: var(--surface);
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 16px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }
        h1, h2 {
            margin-top: 0;
        }
        button {
            border: 0;
            border-radius: 8px;
            padding: 10px 14px;
            color: #fff;
            background: var(--accent);
            cursor: pointer;
        }
        button:hover { background: var(--accent-strong); }
        .danger {
            background: var(--danger);
        }
        .danger:hover {
            background: #991b1b;
        }
        input[type="text"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            box-sizing: border-box;
            margin-bottom: 12px;
        }
        .message { color: var(--accent-strong); }
        .error { color: var(--danger); }
        ul { padding-left: 18px; }
        .muted { opacity: 0.75; }
        .voters-line { margin-top: 4px; }
    </style>
</head>
<body>
<main class="wrapper">
    <section class="card">
        <h1>Votacão de Restaurantes</h1>
        <p class="muted">
            Data da simulação:
            <?php echo htmlspecialchars($todayLabel . ' - ' . $today, ENT_QUOTES, 'UTF-8'); ?>
        </p>
        <?php if ($message !== null): ?>
            <p class="message"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <?php if ($error !== null): ?>
            <p class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="advance_day">
            <button type="submit" <?php echo $todayDayOfWeek >= 5 ? 'disabled' : ''; ?>>
                Avançar dia
            </button>
        </form>
        <form method="post" style="margin-top: 10px;">
            <input type="hidden" name="action" value="reset_simulation">
            <button class="danger" type="submit">
                Resetar simulação
            </button>
        </form>
    </section>

    <section class="card">
        <h2>Votos de hoje</h2>
        <?php if ($votes === []): ?>
            <p>Nenhum voto registrado hoje.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($votes as $vote): ?>
                    <li>
                        <?php echo htmlspecialchars($vote['restaurant_name'], ENT_QUOTES, 'UTF-8'); ?>
                        (<?php echo (int) $vote['total_votes']; ?> voto(s))
                        <?php if (($vote['voters_label'] ?? '') !== ''): ?>
                            <div class="voters-line">
                                <?php echo htmlspecialchars((string) $vote['voters_label'], ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Registrar voto</h2>
        <p class="muted">
            Aviso: O nome do profissional não pode se repetir no mesmo dia
            (ex.: "Ana" e "ana" contam como o mesmo nome).
        </p>
        <form method="post">
            <input type="hidden" name="action" value="vote">
            <label for="professional_name">Seu nome</label>
            <input id="professional_name" name="professional_name" type="text" required>

            <p>Escolha um restaurante:</p>
            <?php foreach ($restaurants as $index => $restaurant): ?>
                <label>
                    <input
                        type="radio"
                        name="restaurant_id"
                        value="<?php echo (int) $restaurant['id']; ?>"
                        <?php echo $index === 0 ? 'checked' : ''; ?>
                    >
                    <?php echo htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8'); ?>
                </label><br>
            <?php endforeach; ?>
            <br>
            <button type="submit">Votar</button>
        </form>
    </section>

    <section class="card">
        <h2>Resultado da votacão</h2>
        <?php if ($winner === null): ?>
            <p>Nenhum resultado disponível ainda.</p>
        <?php else: ?>
            <p>
                Restaurante escolhido:
                <strong><?php echo htmlspecialchars($winner['restaurant_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php if (($winner['is_final'] ?? false) === true): ?>
                    <span class="muted">(resultado final)</span>
                <?php else: ?>
                    <span class="muted">(resultado parcial)</span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="close_voting">
            <button type="submit">Fechar votacão do dia</button>
        </form>
    </section>
</main>
</body>
</html>
