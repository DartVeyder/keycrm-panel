<?php

require_once dirname(__DIR__) . '/vendor/autoload.php'; // Переконайтеся, що підключено автозавантажувач Composer

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Клас для створення платежів через API "Автоклієнт" ПриватБанку.
 * Реалізовано згідно з документацією: створення платежу та створення з прогнозом.
 */
class PrivatBankPayment
{
    private string $token;
    private Client $client;
    
    // Базовий URL API
    private const BASE_URL = 'https://acp.privatbank.ua/api/proxy/payment';
    private const STATEMENTS_URL = 'https://acp.privatbank.ua/api/statements/transactions';
    
    // Ендпоінти
    private const URL_CREATE = '/create';
    private const URL_CREATE_PRED = '/create_pred';

    /**
     * Конструктор класу.
     * @param string $token Токен доступу (з налаштувань Автоклієнта)
     */
    public function __construct(string $token)
    {
        // Очищуємо токен від пробілів та випадково вставленого на початку IBAN рахунку
        $token = trim($token);
        if (preg_match('/^UA\d{27}\s+(.+)$/i', $token, $m)) {
            $token = trim($m[1]);
        }
        $this->token = $token;
        // Ініціалізація клієнта Guzzle
        $this->client = new Client([
            'timeout'  => 30.0,
            'http_errors' => false, // Не викидати виключення на 4xx/5xx кодах, обробляємо вручну
            'verify' => true, // Перевірка SSL сертифікатів
        ]);
    }

    /**
     * Створення платежу (без прогнозу).
     * URL: https://acp.privatbank.ua/api/proxy/payment/create
     * * @param array $paymentData Масив даних платежу (document_number, recipient_account тощо)
     * @return array Відповідь API (JSON)
     * @throws Exception
     */
    public function create(array $paymentData): array
    {
        return $this->sendPostRequest(self::URL_CREATE, $paymentData);
    }

    /**
     * Створення платежу з прогнозом.
     * URL: https://acp.privatbank.ua/api/proxy/payment/create_pred
     * * @param array $paymentData Масив даних платежу
     * @return array Відповідь API (JSON)
     * @throws Exception
     */
    public function createWithForecast(array $paymentData): array
    {
        return $this->sendPostRequest(self::URL_CREATE_PRED, $paymentData);
    }

    /**
     * Отримання списку транзакцій (виписки) за рахунком за період через API Автоклієнта.
     *
     * @param string $iban IBAN рахунку ФОП/ТОВ
     * @param string $startDate Початкова дата у форматі DD-MM-YYYY
     * @param string $endDate Кінцева дата у форматі DD-MM-YYYY
     * @return array Масив транзакцій
     * @throws Exception
     */
    public function getTransactions(string $iban, string $startDate, string $endDate): array
    {
        $allTransactions = [];
        $followId = null;
        $maxPages = 20;

        for ($page = 0; $page < $maxPages; $page++) {
            $query = [
                'acc'       => trim($iban),
                'startDate' => $startDate,
                'endDate'   => $endDate,
                'limit'     => 100,
            ];
            if ($followId !== null && $followId !== '') {
                $query['followId'] = $followId;
            }

            try {
                $response = $this->client->request('GET', self::STATEMENTS_URL, [
                    'headers' => [
                        'Content-Type' => 'application/json;charset=utf8',
                        'token'        => $this->token,
                        'User-Agent'   => 'PrivatBank-Autoclient-PHP'
                    ],
                    'query' => $query
                ]);

                $statusCode = $response->getStatusCode();
                $content = $response->getBody()->getContents();
                $decoded = json_decode($content, true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    throw new Exception("ПриватБанк повернув некоректну відповідь виписки (помилка JSON: " . json_last_error_msg() . ")");
                }

                if ($statusCode >= 400) {
                    $this->handleError($statusCode, $decoded);
                }

                $rows = $decoded['transactions'] ?? [];
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        $allTransactions[] = $row;
                    }
                }

                $hasNext = !empty($decoded['exist_next_page']);
                $nextId = $decoded['next_page_id'] ?? null;
                if (!$hasNext || empty($nextId)) {
                    break;
                }
                $followId = (string)$nextId;
            } catch (GuzzleException $e) {
                throw new Exception("Помилка з'єднання з ПриватБанком (виписка): " . $e->getMessage());
            }
        }

        return $allTransactions;
    }

    /**
     * Пошук вихідної транзакції повернення у виписці ПриватБанку за останні N днів.
     *
     * @param string $iban IBAN рахунку ФОП/ТОВ
     * @param string|int $orderId Номер замовлення KeyCRM
     * @param float|null $amount Очікувана сума повернення
     * @param string|null $ref Відомий REF платежу
     * @param string|null $docNumber Номер документа (наприклад AC377433)
     * @param int $daysBack Глибина пошуку у днях
     * @return array|null Знайдена транзакція або null
     * @throws Exception
     */
    public function findRefundTransaction(
        string $iban,
        $orderId,
        ?float $amount = null,
        ?string $ref = null,
        ?string $docNumber = null,
        int $daysBack = 14,
        ?int &$scannedCount = null
    ): ?array {
        $endDate = date('d-m-Y');
        $startDate = date('d-m-Y', strtotime("-{$daysBack} days"));
        $transactions = $this->getTransactions($iban, $startDate, $endDate);
        $scannedCount = count($transactions);

        if (empty($transactions)) {
            return null;
        }

        $orderIdStr = trim((string)$orderId);
        $refClean = $ref !== null ? trim($ref) : '';
        $docCandidates = array_filter([
            $docNumber !== null ? trim($docNumber) : '',
            $orderIdStr !== '' ? "AC{$orderIdStr}" : '',
            $orderIdStr !== '' ? "AC{$orderIdStr}2" : '',
        ]);

        foreach ($transactions as $tr) {
            // Цікавлять лише вихідні платежі (списання з рахунку ФОП)
            $tranType = strtoupper((string)($tr['TRANTYPE'] ?? ''));
            if ($tranType !== '' && $tranType !== 'D') {
                continue;
            }

            $trRef = trim((string)($tr['REF'] ?? ''));
            $trDoc = trim((string)($tr['NUM_DOC'] ?? ''));
            $trOsnd = (string)($tr['OSND'] ?? '');
            $trSumRaw = isset($tr['SUM']) ? (float)$tr['SUM'] : (isset($tr['SUM_E']) ? (float)$tr['SUM_E'] : 0.0);
            $trSum = abs($trSumRaw);

            if ($refClean !== '' && $trRef !== '' && strcasecmp($trRef, $refClean) === 0) {
                return $tr;
            }

            if ($trDoc !== '' && in_array($trDoc, $docCandidates, true)) {
                return $tr;
            }

            if ($orderIdStr !== '' && preg_match('/(?<!\d)' . preg_quote($orderIdStr, '/') . '(?!\d)/u', $trOsnd)) {
                if ($amount === null || $amount <= 0 || abs($trSum - $amount) < 0.05) {
                    return $tr;
                }
            }
        }

        return null;
    }

    /**
     * Валідація та підготовка даних перед відправкою.
     * Згідно документації: "Усі реквізити типу string".
     * * @param array $data
     * @return array
     */
    private function prepareData(array $data): array
    {
        $prepared = [];
        foreach ($data as $key => $value) {
            // Примусове приведення до рядка
            $prepared[$key] = (string) $value;
        }
        return $prepared;
    }

    /**
     * Внутрішній метод відправки POST запиту.
     * * @param string $endpoint
     * @param array $data
     * @return array
     * @throws Exception
     */
    private function sendPostRequest(string $endpoint, array $data): array
    {
        $url = self::BASE_URL . $endpoint;
        
        // Формуємо JSON з кодуванням UNICODE (щоб зберегти кирилицю)
        $jsonData = json_encode($this->prepareData($data), JSON_UNESCAPED_UNICODE);

        try {
            $response = $this->client->request('POST', $url, [
                'headers' => [
                    'Content-Type' => 'application/json;charset=utf-8', // Явно вказуємо utf-8
                    'token'        => $this->token,
                    'User-Agent'   => 'PrivatBank-Autoclient-PHP'
                ],
                'body' => $jsonData
            ]);

            $statusCode = $response->getStatusCode();
            $content = $response->getBody()->getContents();

            $decodedResponse = json_decode($content, true);

            // Перевірка на помилку декодування JSON
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception("ПриватБанк повернув некоректну відповідь (помилка JSON: " . json_last_error_msg() . ")");
            }

            // Обробка HTTP кодів помилок (400, 401, 500 тощо)
            if ($statusCode >= 400) {
                $this->handleError($statusCode, $decodedResponse);
            }

            return $decodedResponse;

        } catch (GuzzleException $e) {
            throw new Exception("Помилка з'єднання з ПриватБанком: " . $e->getMessage());
        }
    }

    /**
     * Обробка помилок API згідно документації та переклад у зрозумілий текст.
     *
     * @param int $httpCode
     * @param array|null $responseBody
     * @throws Exception
     */
    private function handleError(int $httpCode, ?array $responseBody)
    {
        $rawMessage = trim((string)($responseBody['message'] ?? ''));
        $serviceCode = trim((string)($responseBody['serviceCode'] ?? ''));

        $humanMessage = $this->translateErrorMessage($httpCode, $rawMessage, $serviceCode);

        throw new Exception($humanMessage, $httpCode);
    }

    /**
     * Перетворює технічні коди й тексти помилок ПриватБанку на зрозумілу українську.
     */
    private function translateErrorMessage(int $httpCode, string $rawMessage, string $serviceCode): string
    {
        $lower = mb_strtolower($rawMessage);
        $codeLower = mb_strtolower($serviceCode);
        $haystack = $lower . ' ' . $codeLower;

        $patterns = [
            // Авторизація та токен
            'id is null by token'          => 'Невірний або обрізаний токен ПриватБанку (відсутній ID на початку токена). Оновіть токен у налаштуваннях.',
            'invalid_token'                => 'Недійсний або прострочений токен ПриватБанку. Оновіть токен у налаштуваннях.',
            'invalid token'                => 'Недійсний або прострочений токен ПриватБанку. Оновіть токен у налаштуваннях.',
            'authentication failed'        => 'Помилка автентифікації в ПриватБанку. Перевірте токен та права доступу до Автоклієнта.',
            'access forbidden'             => 'Доступ до API ПриватБанку заборонено. Перевірте права користувача в Приват24 для бізнесу.',
            'err_no_otp_pass'              => 'Операція потребує OTP-підтвердження в Приват24 для бізнесу.',
            'err_wrong_otp'                => 'Невірний одноразовий пароль (OTP) для операції в Приват24.',

            // Серверні збої та недоступність Автоклієнта
            'acm0006'                      => 'Внутрішня помилка сервера Автоклієнта ПриватБанку (ACM0006). Спробуйте повторити пізніше або перевірте IBAN, ЄДРПОУ, ПІБ і чи не дублюється номер платежу.',
            'uncaught error'               => 'Внутрішня помилка сервера Автоклієнта ПриватБанку. Спробуйте повторити пізніше або перевірте реквізити отримувача.',
            'pac02'                        => 'Сервіс платежів ПриватБанку тимчасово недоступний (PAC02). Спробуйте повторити пізніше.',
            'temporarily unavailable'      => 'Сервіс ПриватБанку тимчасово недоступний. Спробуйте повторити пізніше.',
            'err_internal_server_error'    => 'Внутрішня помилка сервера ПриватБанку. Спробуйте повторити пізніше.',

            // Реквізити платежу
            'mfo_b'                        => 'Некоректний рахунок отримувача (IBAN) — не вдалося визначити МФО банку.',
            'pmtsrv0113'                   => 'Недійсний або неіснуючий рахунок отримувача (IBAN). Перевірте реквізити клієнта.',
            'invalid account of the recipient' => 'Недійсний або неіснуючий рахунок отримувача (IBAN). Перевірте реквізити клієнта.',
            'err_wrong_account'            => 'Некоректний рахунок (IBAN) платника або отримувача.',
            'err_wrong_card_id'            => 'Некоректний номер картки отримувача.',
            'recipient_account'            => 'Некоректний IBAN рахунок отримувача.',
            'payer_account'                => 'Некоректний IBAN рахунок платника у налаштуваннях ФОП/ТОВ.',
            'recipient_nceo'               => 'Некоректний ЄДРПОУ / ІПН отримувача.',
            'nceo'                         => 'Некоректний ЄДРПОУ / ІПН отримувача.',
            'edrpou'                       => 'Некоректний ЄДРПОУ / ІПН отримувача.',
            'okpo'                         => 'Некоректний ЄДРПОУ / ІПН отримувача.',
            'pmtmdl0016'                   => 'Вказано одночасно і картку, і рахунок отримувача.',
            'payment_amount'               => 'Некоректна сума платежу.',
            'document_number'              => 'Некоректний або дубльований номер документа платежу.',
            'duplicate'                    => 'Платіж із таким номером документа вже існує в Приват24.',
            'err_incorrect_json'           => 'Некоректний формат JSON-запиту до ПриватБанку.',

            // Кошти та ліміти
            'insufficient'                 => 'Недостатньо коштів на рахунку ФОП/ТОВ для проведення повернення.',
            'not enough'                   => 'Недостатньо коштів на рахунку ФОП/ТОВ для проведення повернення.',
            'недостаточно'                 => 'Недостатньо коштів на рахунку ФОП/ТОВ для проведення повернення.',
            'недостатньо'                  => 'Недостатньо коштів на рахунку ФОП/ТОВ для проведення повернення.',
        ];

        foreach ($patterns as $needle => $translated) {
            if (strpos($haystack, $needle) !== false) {
                return ($serviceCode !== '' && strpos($translated, $serviceCode) === false)
                    ? "{$translated} [Код: {$serviceCode}]"
                    : $translated;
            }
        }

        if ($httpCode === 401 || $httpCode === 403) {
            return 'Помилка авторизації в ПриватБанку — перевірте токен і права доступу в Приват24 для бізнесу.';
        }

        if ($httpCode === 429) {
            return 'Забагато запитів до ПриватБанку (ліміт API). Спробуйте повторити через кілька хвилин.';
        }

        if ($httpCode >= 500) {
            $suffix = $serviceCode !== '' ? " [Код: {$serviceCode}]" : '';
            return "Тимчасовий збій на сервері ПриватБанку (HTTP {$httpCode}). Спробуйте повторити пізніше.{$suffix}";
        }

        $message = "Помилка ПриватБанку ({$httpCode})";
        if ($rawMessage !== '') {
            $message .= ": {$rawMessage}";
        }
        if ($serviceCode !== '') {
            $message .= " [Код: {$serviceCode}]";
        }

        return $message;
    }
}
