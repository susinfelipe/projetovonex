<?php

declare(strict_types=1);

final class Database
{
    private string $databaseFile;

    public function __construct(string $databaseFile)
    {
        $this->databaseFile = $databaseFile;
        $directory = dirname($this->databaseFile);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        $this->initialize();
    }

    public function read(): array
    {
        if (!is_file($this->databaseFile)) {
            $this->initialize();
        }

        $content = file_get_contents($this->databaseFile);
        if ($content === false || $content === '') {
            return $this->defaultData();
        }

        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            return $this->defaultData();
        }

        return $decoded;
    }

    public function write(array $data): void
    {
        $fp = fopen($this->databaseFile, 'c+');
        if ($fp === false) {
            throw new RuntimeException('Nao foi possível abrir o arquivo de dados.');
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Nao foi possível bloquear o arquivo de dados.');
            }

            ftruncate($fp, 0);
            rewind($fp);
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new RuntimeException('Nao foi possível serializar os dados.');
            }

            fwrite($fp, $json);
            fflush($fp);
            flock($fp, LOCK_UN);
        } finally {
            fclose($fp);
        }
    }

    private function initialize(): void
    {
        if (is_file($this->databaseFile) && filesize($this->databaseFile) > 0) {
            return;
        }

        $this->write($this->defaultData());
    }

    private function defaultData(): array
    {
        return [
            'restaurants' => [
                ['id' => 1, 'name' => 'McDonalds'],
                ['id' => 2, 'name' => 'Burguer King'],
                ['id' => 3, 'name' => 'Subway'],
                ['id' => 4, 'name' => 'Baitakão'],
                ['id' => 5, 'name' => 'Sushi.com'],
            ],
            'votes' => [],
            'daily_winners' => [],
            'next_vote_id' => 1,
            'next_daily_winner_id' => 1,
        ];
    }
}
