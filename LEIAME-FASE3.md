# Findster API — Fase 3 (autenticação e utilizadores)

## Instalar
1. Copiar os ficheiros do pacote para o projecto (substituem app/Providers/AppServiceProvider.php e routes/api.php).
2. php artisan migrate
3. php artisan test

## .env (confirmar)
FRONTEND_URL=http://localhost:3000
SANCTUM_STATEFUL_DOMAINS=localhost:3000
MAIL_MAILER=log        # em desenvolvimento, o email de recuperação aparece em storage/logs/laravel.log

## Testar à mão (Postman/Insomnia)
Os endpoints de sessão só funcionam em pedidos "stateful":
- enviar o cabeçalho  Origin: http://localhost:3000
- 1.º GET http://localhost:8000/sanctum/csrf-cookie
- depois enviar o cookie XSRF-TOKEN no cabeçalho X-XSRF-TOKEN em cada POST/PATCH/PUT
