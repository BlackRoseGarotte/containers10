# IWNO10: Управление секретами в контейнерах

## Цель работы  
Целью работы является знакомство с методами управления секретами в контейнерах.

## Задание  
Создать многосервисное приложение с контейнерами, использующими секреты.

## Ход работы

**1. Подготовка проекта и рефакторинг кода под MySQL**  
Был создан репозиторий `containers10` на базе предыдущей лабораторной работы `containers08`. Поскольку задача требует использования внешней СУБД, приложение было переведено с SQLite на MariaDB.

Для этого был изменен класс `Database` в файле `modules/database.php`. Конструктор теперь принимает три аргумента вместо одного пути к файлу, что позволяет гибко подключаться к разным серверам баз данных:

```php
public function __construct(string $dsn, string $username, string $password) {
    // Инициализация PDO с переданными учетными данными
    $this->pdo = new PDO($dsn, $username, $password);
    $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
}
```

В файле `index.php` обновлена логика инициализации соединения. Вместо пути к SQLite формируется DSN-строка для MySQL:

```php
$dsn = "mysql:host={$config['db']['host']};dbname={$config['db']['database']};charset=utf8";
$db = new Database($dsn, $config['db']['username'], $config['db']['password']);
```

Конфигурационный файл `config.php` на этом этапе был настроен на чтение данных из стандартных переменных окружения:

```php
$config['db']['host'] = getenv('MYSQL_HOST');
$config['db']['database'] = getenv('MYSQL_DATABASE');
$config['db']['username'] = getenv('MYSQL_USER');
$config['db']['password'] = getenv('MYSQL_PASSWORD');
```

**2. Обновление Dockerfile для поддержки MySQL**  
Так как PHP по умолчанию не содержит драйверов для всех баз данных, в `Dockerfile` была заменена установка расширения `pdo_sqlite` на `pdo_mysql`:

```dockerfile
FROM php:7.4-fpm AS base

# Установка зависимостей и расширение pdo_mysql вместо sqlite
RUN apt-get update && \
    apt-get install -y libzip-dev && \
    docker-php-ext-install pdo_mysql

COPY site /var/www/html
```

**3. Создание секретов**  
Для изоляции паролей от кода и конфигурационных файлов была создана директория `secrets/` в корне проекта. В ней размещены три текстовых файла без расширений, содержащих только значения параметров:

*   `secrets/root_secret`: содержит пароль суперпользователя БД.
*   `secrets/user`: содержит имя пользователя приложения.
*   `secrets/secret`: содержит пароль пользователя приложения.

Такой подход позволяет хранить конфиденциальные данные отдельно от репозитория кода. Потенциально можно добавить папку `secrets` в `.gitignore`, однако, посколько это учебный проект, направленный на изучение секретов, это шаг был пропущен.

**4. Настройка docker-compose.yaml**  
Файл компоновки был переработан. Добавлена глобальная секция `secrets`, которая связывает файлы на хост-машине с внутренними идентификаторами Docker:

```yaml
secrets:
  root_secret:
    file: ./secrets/root_secret
  user:
    file: ./secrets/user
  secret:
    file: ./secrets/secret
```

Сервис `database` поддерживает специальный синтаксис переменных окружения с суффиксом `_FILE`. Это позволяет образу самостоятельно считывать содержимое файла секрета и использовать его как значение переменной:

```yaml
database:
  image: mariadb:latest
  environment:
    MYSQL_ROOT_PASSWORD_FILE: /run/secrets/root_secret
    MYSQL_DATABASE: my_database
    MYSQL_USER_FILE: /run/secrets/user
    MYSQL_PASSWORD_FILE: /run/secrets/secret
  secrets:
    - root_secret
    - user
    - secret
  networks:
    - backend
```

Сервис `backend` также получает доступ к секретам для подключения к БД:

```yaml
backend:
  build:
    context: .
    dockerfile: Dockerfile
  environment:
    MYSQL_HOST: database
    MYSQL_DATABASE: my_database
  secrets:
    - user
    - secret
  networks:
    - backend
    - frontend
```

**5. Адаптация PHP-приложения для чтения секретов**  
Поскольку PHP-код не имеет встроенной поддержки суффикса `_FILE`, логика чтения конфигурации в `config.php` была изменена вручную. Вместо `getenv()` используется функция `file_get_contents()`, которая читает данные напрямую из виртуальной файловой системы `/run/secrets/`, куда Docker монтирует секреты:

```php
$config['db']['host'] = getenv('MYSQL_HOST');
$config['db']['database'] = getenv('MYSQL_DATABASE');

$config['db']['username'] = trim(file_get_contents('/run/secrets/user'));
$config['db']['password'] = trim(file_get_contents('/run/secrets/secret'));
```

**6. Проверка работоспособности и безопасности**  
После запуска стека командой `docker compose up -d` приложение успешно подключилось к базе данных, используя учетные данные из файлов.

Для оценки уровня безопасности был использован инструмент Docker Scout:

```bash
docker scout quickview containers10-backend
```

Анализ показал наличие уязвимостей в базовом образе `php:7.4-fpm`. Инструмент рекомендует обновление до более свежей версии PHP (`php:8-fpm`) для снижения количества уязвимостей.

![pic](images/scout_result.png)

## Ответы на вопросы

**1. Почему плохо передавать секреты в образ при сборке?**  
Секреты, переданные через ARG или ENV при сборке, остаются в истории слоев образа. Их можно извлечь командой docker history, даже если файл был удален в последующих слоях, что делает метод небезопасным.

**2. Как можно безопасно управлять секретами в контейнерах?**  
Безопасное управление секретами требует отделения данных от кода. В Docker для этого используют Secrets, которые монтируют пароли как файлы в защищенную память, исключая их из логов, переменных окружения и слоев образа. Для сложных систем применяют внешние хранилища, такие как HashiCorp Vault.

**3. Как использовать Docker Secrets для управления конфиденциальной информацией?**  
Использование Docker Secrets включает объявление секретов в docker-compose.yaml, подключение их к сервисам и чтение данных из /run/secrets/. Образы баз данных поддерживают это нативно через переменные с суффиксом _FILE, а пользовательские приложения требуют явного чтения файлов функциями ввода-вывода.

## Выводы
В ходе работы было настроено безопасное хранение паролей с помощью Docker Secrets, чтобы они не лежали в открытом виде в коде или файлах конфигурации. Пароли теперь хранятся в отдельных файлах и монтируются в контейнеры, а PHP-приложение читает их напрямую из этих файлов. Также проверка через Docker Scout показала, что даже при правильной работе с секретами важно обновлять базовые образы, так как старые версии могут содержать уязвимости.