# Slot Booking Service

Сервис управления бронированием слотов с ограниченной вместимостью.

## Требования

- PHP 8.2+
- Laravel 12.x
- MySQL 8.0+
- Redis (для кэширования и блокировок)

## Установка

### Через Docker

Разверните контейнер:

```bash
docker compose up -d --build 
```
### Напрямую через встроенный сервер

1. Установите зависимости:
   
```bash
composer install
```

1. Настройте .env файл:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=slot_booking
DB_USERNAME=root
DB_PASSWORD=

...
REDIS_HOST=redis
```

3. Запустите миграции и сиды:

```bash
php artisan migrate
php artisan db:seed
```

4. Запустите сервер:

```bash
php artisan serve
```

## Использование

1. Получение доступных слотов:
```bash
curl -X GET http://localhost:8063/api/slots/availability
```

2. Создание холда:
```bash
curl -X POST http://localhost:8063/api/slots/1/hold \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: $(uuidgen)" \
  -d '{"user_email": "user@example.com"}'
```

3. Подтверждение холда:
```bash
curl -X POST http://localhost:8063/api/holds/1/confirm
```

4. Отмена холда:
```bash
curl -X DELETE http://localhost:8063/api/holds/1
```

## Тестирование сценариев
### 1. Проверка доступности слотов
```bash
curl -s http://localhost:8063/api/slots/availability | jq
```
### 2. Создание холда с идемпотентностью
```bash
IDEMPOTENCY_KEY=$(uuidgen)
curl -s -X POST http://localhost:8063/api/slots/1/hold \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY" \
  -H "Content-Type: application/json" \
  -d '{"user_email": "test@example.com"}' | jq

# Повторный запрос с тем же ключом
curl -s -X POST http://localhost:8063/api/slots/1/hold \
  -H "Idempotency-Key: $IDEMPOTENCY_KEY" \
  -H "Content-Type: application/json" \
  -d '{"user_email": "test@example.com"}' | jq
```