# CheckAI

CheckAI is a service for monitoring AI bot visits to websites. It reads Nginx/Apache2 access logs in `combined` format, identifies known bots, and displays statistics by website, company, bot, and requested page.

The web dashboard and collector run on PHP 8.3, and data is stored in SQLite. CheckAI is designed for website owners and teams who want to understand how AI services access their content.

## Features

- Collection and parsing of Nginx/Apache2 access logs in `combined` format;
- AI bot identification using configurable User-Agent signatures;
- Reports, rankings, and a request log with filters;
- Management of websites, bots, companies, and users through the web dashboard;
- Manual or automatic data collection and daily digests;
- Local data storage in SQLite.

Daily digests include only requests from IP-verified bots with HTTP status 200.

# CheckAI для вашего сервера

CheckAI — сервис для мониторинга обращений ИИ-ботов к сайтам. Он читает access-логи Nginx/Apache2 в формате `combined`, распознаёт известных ботов и показывает статистику по сайтам, компаниям, ботам и запрошенным страницам.

Веб-панель и сборщик работают на PHP 8.3, данные хранятся в SQLite. Проект подходит владельцам сайтов и командам, которым важно понимать, как ИИ-сервисы обращаются к их контенту.

## Возможности

- сбор и разбор access-логов Nginx/Apache2 в формате `combined`;
- распознавание ИИ-ботов по настраиваемым сигнатурам User-Agent;
- отчёты, рейтинги и журнал запросов с фильтрами;
- управление сайтами, ботами, компаниями и пользователями из веб-панели;
- ручной или автоматический сбор данных и ежедневные дайджесты;
- локальное хранение данных в SQLite.

В ежедневные дайджесты входят только запросы ботов, подтверждённых по IP, со статусом HTTP 200.

![Продукт CheckAI для аналитики посещаемости ИИ ботами](marketing/checkai-hero.png)

## Демонстрация интерфейса

### Отчёты по сайтам

![Страница отчётов CheckAI со статистикой по сайтам](marketing/example0.png)

### Наглядные графики

![Страница графиков CheckAI со статистикой по запросам](marketing/example-graph0.png)

### Рейтинг обращений ИИ-ботов

![Страница рейтинга ботов в CheckAI](marketing/example1.png)

### Настройки и каталог ботов

![Страница настроек CheckAI с каталогом компаний и ботов](marketing/example2.png)

## Условия использования

Физические лица, некоммерческие и образовательные организации могут бесплатно использовать CheckAI в некоммерческих целях. Использование в платных образовательных услугах и иное коммерческое использование требуют предварительного письменного разрешения и отдельной коммерческой лицензии.

## Документы проекта

- [Техническая документация](TECHNICAL.md)
- [Безопасность](SECURITY.md)
- [Решения и состояние проекта](DECISIONS.md)
- [Шаблон Pull Request](.github/PULL_REQUEST_TEMPLATE.md)
- [Коммерческая лицензия](COMMERCIAL.md)
- [Правила участия в проекте](CONTRIBUTING.md)
- [Уведомления о стороннем ПО](NOTICE.md)
- [Лицензионное соглашение](LICENSE)

## Лицензия

Этот проект распространяется по проприетарной лицензии.

**Бесплатное использование разрешено физическим лицам, некоммерческим и образовательным организациям** в некоммерческих целях.

**Коммерческое использование требует предварительного письменного разрешения и отдельной коммерческой лицензии.** К нему относится использование другими юридическими лицами и индивидуальными предпринимателями независимо от прибыли, а также применение продукта в платных услугах, включая образовательные, для автоматизации коммерческой деятельности или в целях извлечения прямой или косвенной прибыли.

Для получения коммерческой лицензии, индивидуальных условий или OEM-интеграции свяжитесь с автором:
* **E-mail:** hello@analitica-ai.ru
* **Telegram:** https://t.me/GregoryR

> *Использование Продукта в нарушение условий данного соглашения автоматически прекращает действие лицензии и может повлечь за собой ответственность согласно законодательству РФ.*

## Установка и техническая документация

Инструкции по установке, настройке и устройству системы находятся в [технической документации](TECHNICAL.md).

Автор репозитория: Григорий Русаков - Эксперт в ИТ и ИИ https://it-rusakov.ru email: greg@it-rusakov.ru 
Эксклюзивный представитель для поставки коммерческих лицензий - Компания "Аналитика. Проекты и решения" https://analitica-soft.ru (ООО "Аналитика СНГ"), email: hello@analitica-ai.ru
