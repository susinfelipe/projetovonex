# Teste Pratico Vonex (PHP)

Projeto em PHP para auxiliar a votacao diaria de restaurante do time, conforme o enunciado.

## Como executar

```bash
php -S localhost:8000 -t public
```

Acesse `http://localhost:8000`.

O arquivo de dados JSON e criado automaticamente em `data/app.json` na primeira execucao.

## Regras atendidas

- Um profissional so pode votar uma vez por dia.
- Um restaurante vencedor nao pode ser repetido na mesma semana.
- O resultado da votacao e exibido na interface.
- Simulacao de semana util com botao para avancar o dia (segunda a sexta).
- Aviso e validacao para evitar repeticao de nomes de profissionais no mesmo dia.
- Exibicao dos nomes de quem votou por restaurante em "Votos de hoje".
- Botao de reset completo da simulacao (limpa votos e vencedores e volta para segunda-feira).

## Estrutura

- `src/Database.php`: persistencia em JSON.
- `src/RestaurantVotingService.php`: regras de negocio.
- `public/index.php`: interface web.

## Melhorias futuras

- Autenticacao de profissionais.
- Testes automatizados (unitarios e integracao).
- API REST separada da interface.
- Auditoria de votos e encerramentos.
