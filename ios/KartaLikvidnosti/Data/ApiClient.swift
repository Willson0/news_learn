import Foundation

/// Ошибка API: несёт http-статус и поля валидации (errors) от Laravel —
/// аналог ApiError из frontend/src/api/client.js.
struct ApiError: LocalizedError {
    /// Что случилось — для понятного текста и экрана ошибки: нет сети, сервер не
    /// ответил вовремя, сбой сервера, истёкшая сессия или обычная ошибка запроса.
    enum Kind { case offline, timeout, server, unauthorized, other }

    let message: String
    let status: Int
    let errors: [String: [String]]
    let kind: Kind

    init(_ message: String, status: Int, errors: [String: [String]] = [:], kind: Kind = .other) {
        self.message = message
        self.status = status
        self.errors = errors
        self.kind = kind
    }

    /// Сетевой сбой (нет интернета или таймаут), а не ответ сервера.
    var isNetwork: Bool { kind == .offline || kind == .timeout }

    static let offlineText = "Нет подключения к интернету"
    static let timeoutText = "Сервер долго не отвечает. Попробуйте ещё раз"
    static let serverText = "Сервер временно недоступен. Попробуйте позже"
    static let expiredText = "Сессия истекла. Войдите снова"
    static let tooManyText = "Слишком много попыток. Подождите минуту и попробуйте снова"

    var errorDescription: String? { message }

    /// Первое сообщение для одного из указанных полей.
    func fieldError(_ fields: String...) -> String? {
        for f in fields { if let m = errors[f]?.first { return m } }
        return nil
    }

    /// Первое сообщение любой ошибки валидации либо общее message.
    var firstError: String { errors.values.first?.first ?? message }
}

/// Часть multipart-запроса: текстовое поле или файл.
struct MultipartPart {
    let name: String
    let filename: String?
    let mime: String?
    let data: Data

    static func text(_ name: String, _ value: String) -> MultipartPart {
        MultipartPart(name: name, filename: nil, mime: nil, data: Data(value.utf8))
    }
    static func file(_ name: String, filename: String, mime: String, data: Data) -> MultipartPart {
        MultipartPart(name: name, filename: filename, mime: mime, data: data)
    }
}

extension Notification.Name {
    /// Сервер ответил 401 на запрос с токеном: сессия истекла, нужен повторный вход.
    static let sessionExpired = Notification.Name("kl.sessionExpired")
}

/// Последний сетевой сбой — экраны ошибки показывают по нему свой текст
/// («Нет подключения к интернету», «Сервер долго не отвечает» …).
@MainActor
final class NetStatus: ObservableObject {
    static let shared = NetStatus()
    @Published private(set) var lastFailure: ApiError.Kind? = nil

    nonisolated static func record(_ kind: ApiError.Kind?) {
        Task { @MainActor in
            if shared.lastFailure != kind { shared.lastFailure = kind }
        }
    }
}

/// Низкоуровневый клиент REST API. Токен Sanctum берётся из TokenStore.
enum ApiClient {
    private static let decoder = JSONDecoder()

    /// Обычный запрос: без ответа дольше 20 с — ошибка «Сервер долго не отвечает»
    /// с «Повторить», а не вечный скелетон.
    static let requestTimeout: TimeInterval = 20
    /// Загрузка файлов (фото, голосовые, обложки) может идти дольше.
    static let uploadTimeout: TimeInterval = 120

    /// Ответы, которые сохраняются на диск: при следующем запуске (в том числе без
    /// сети) лента, чаты, профиль и подписка показываются сразу.
    private static let cachedPaths: Set<String> = ["reports", "chats", "profile", "subscription", "user"]

    private static func makeRequest(_ method: String, _ path: String) throws -> URLRequest {
        // API_BASE_URL задаётся при сборке и может быть введён с ошибкой
        // (пробел, кириллица, пустая строка) — не роняем приложение, а отдаём
        // понятную ошибку, как при отсутствии связи.
        guard let url = URL(string: AppConfig.apiBaseURL + path.trimmingPrefixSlash()) else {
            throw ApiError("Неверный адрес сервера", status: 0)
        }
        var req = URLRequest(url: url)
        if method == "GET" {
            req.cachePolicy = .reloadIgnoringLocalCacheData
            req.setValue("no-cache", forHTTPHeaderField: "Cache-Control")
        }
        req.httpMethod = method
        req.timeoutInterval = requestTimeout
        req.setValue("application/json", forHTTPHeaderField: "Accept")
        if let token = TokenStore.token, !token.isEmpty {
            req.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization")
        }
        return req
    }

    private static func send<T: Decodable>(_ req: URLRequest, as type: T.Type,
                                           delegate: URLSessionTaskDelegate? = nil) async throws -> T {
        let data: Data
        let response: URLResponse
        let sentToken = req.value(forHTTPHeaderField: "Authorization") != nil
        do {
            (data, response) = try await URLSession.shared.data(for: req, delegate: delegate)
        } catch {
            throw networkError(error)
        }
        guard let http = response as? HTTPURLResponse else {
            NetStatus.record(.offline)
            throw ApiError(ApiError.offlineText, status: 0, kind: .offline)
        }
        if let authorization = req.value(forHTTPHeaderField: "Authorization") {
            if http.statusCode == 423 {
                TokenStore.setBlocked(true, authorization: authorization)
            } else if http.statusCode == 200 && ["user", "subscription"].contains(req.url?.lastPathComponent ?? "") {
                TokenStore.setBlocked(false, authorization: authorization)
            }
        }
        if http.statusCode == 401 && sentToken {
            // Токен больше не действует: выходим на экран входа с пояснением.
            TokenStore.token = nil
            OfflineCache.clear()
            NetStatus.record(nil)
            DispatchQueue.main.async { NotificationCenter.default.post(name: .sessionExpired, object: nil) }
            throw ApiError(ApiError.expiredText, status: 401, kind: .unauthorized)
        }

        if !(200..<300).contains(http.statusCode) {
            let err = parseError(data: data, status: http.statusCode)
            NetStatus.record(err.kind == .server ? .server : nil)
            throw err
        }
        NetStatus.record(nil)
        if req.httpMethod == "GET", let path = req.url.flatMap(cachePath) {
            OfflineCache.save(data, for: path)
        }
        if T.self == EmptyResponse.self {
            return EmptyResponse() as! T
        }
        do {
            return try decoder.decode(T.self, from: data)
        } catch {
            throw ApiError("Не удалось разобрать ответ сервера", status: http.statusCode)
        }
    }

    /// Сетевой сбой → понятная ошибка. Отмена (ушли с экрана) — CancellationError,
    /// её экраны молча пропускают, а не показывают «нет связи».
    private static func networkError(_ error: Error) -> Error {
        if error is CancellationError || Task.isCancelled { return CancellationError() }
        let code = (error as? URLError)?.code
        switch code {
        case .cancelled?:
            return CancellationError()
        case .timedOut?:
            NetStatus.record(.timeout)
            return ApiError(ApiError.timeoutText, status: 0, kind: .timeout)
        case .notConnectedToInternet?, .networkConnectionLost?, .dataNotAllowed?, .internationalRoamingOff?,
             .cannotFindHost?, .cannotConnectToHost?, .dnsLookupFailed?, .callIsActive?:
            NetStatus.record(.offline)
            return ApiError(ApiError.offlineText, status: 0, kind: .offline)
        default:
            NetStatus.record(.offline)
            return ApiError("Нет связи с сервером", status: 0, kind: .offline)
        }
    }

    /// Путь запроса относительно API без query — если ответ нужно сохранить на диск.
    private static func cachePath(_ url: URL) -> String? {
        guard url.query == nil || url.query?.isEmpty == true,
              let base = URL(string: AppConfig.apiBaseURL) else { return nil }
        var path = url.path
        let basePath = base.path
        if !basePath.isEmpty, basePath != "/", path.hasPrefix(basePath) { path = String(path.dropFirst(basePath.count)) }
        path = path.trimmingCharacters(in: CharacterSet(charactersIn: "/"))
        return cachedPaths.contains(path) ? path : nil
    }

    /// Сохранённый ответ из кэша на диске и время, когда он пришёл.
    static func cached<T: Decodable>(_ path: String, as type: T.Type) -> (value: T, savedAt: Date)? {
        guard let (data, date) = OfflineCache.load(path), let value = try? decoder.decode(T.self, from: data) else { return nil }
        return (value, date)
    }

    private static func parseError(data: Data, status: Int) -> ApiError {
        var message = "Ошибка запроса (\(status))"
        var errors: [String: [String]] = [:]
        // Сбой сервера и лимит запросов — свой человеческий текст, без кодов и английских фраз.
        if status >= 500 { return ApiError(ApiError.serverText, status: status, kind: .server) }
        if status == 429 { return ApiError(ApiError.tooManyText, status: status) }
        if let obj = try? JSONSerialization.jsonObject(with: data) as? [String: Any] {
            if let m = obj["message"] as? String, !m.isEmpty { message = m }
            if let errs = obj["errors"] as? [String: Any] {
                for (key, value) in errs {
                    if let arr = value as? [String] {
                        errors[key] = arr
                    } else if let arr = value as? [Any] {
                        errors[key] = arr.compactMap { $0 as? String }
                    } else if let s = value as? String {
                        errors[key] = [s]
                    }
                }
            }
        }
        return ApiError(message, status: status, errors: errors)
    }

    // MARK: - JSON verbs

    static func get<T: Decodable>(_ path: String, as type: T.Type) async throws -> T {
        try await send(makeRequest("GET", path), as: type)
    }

    static func post<T: Decodable>(_ path: String, body: [String: Any?]? = nil, as type: T.Type) async throws -> T {
        try await send(jsonRequest("POST", path, body: body), as: type)
    }

    static func put<T: Decodable>(_ path: String, body: [String: Any?]? = nil, as type: T.Type) async throws -> T {
        try await send(jsonRequest("PUT", path, body: body), as: type)
    }

    static func delete<T: Decodable>(_ path: String, as type: T.Type) async throws -> T {
        try await send(makeRequest("DELETE", path), as: type)
    }

    static func delete<T: Decodable>(_ path: String, body: [String: Any?], as type: T.Type) async throws -> T {
        try await send(jsonRequest("DELETE", path, body: body), as: type)
    }

    private static func jsonRequest(_ method: String, _ path: String, body: [String: Any?]?) throws -> URLRequest {
        var req = try makeRequest(method, path)
        if let body = body {
            // Убираем nil-значения (как JSON.stringify опускает undefined).
            var clean: [String: Any] = [:]
            for (k, v) in body { if let v = v { clean[k] = v } }
            req.setValue("application/json", forHTTPHeaderField: "Content-Type")
            req.httpBody = try? JSONSerialization.data(withJSONObject: clean)
        }
        return req
    }

    // MARK: - Multipart (загрузка файлов)

    static func multipart<T: Decodable>(_ path: String, parts: [MultipartPart], as type: T.Type,
                                        progress: (@Sendable (Double) -> Void)? = nil) async throws -> T {
        var req = try makeRequest("POST", path)
        req.timeoutInterval = uploadTimeout
        let boundary = "Boundary-\(UUID().uuidString)"
        req.setValue("multipart/form-data; boundary=\(boundary)", forHTTPHeaderField: "Content-Type")
        var body = Data()
        func append(_ s: String) { body.append(Data(s.utf8)) }
        for part in parts {
            append("--\(boundary)\r\n")
            if let filename = part.filename {
                append("Content-Disposition: form-data; name=\"\(part.name)\"; filename=\"\(filename)\"\r\n")
                append("Content-Type: \(part.mime ?? "application/octet-stream")\r\n\r\n")
                body.append(part.data)
                append("\r\n")
            } else {
                append("Content-Disposition: form-data; name=\"\(part.name)\"\r\n\r\n")
                body.append(part.data)
                append("\r\n")
            }
        }
        append("--\(boundary)--\r\n")
        req.httpBody = body
        return try await send(req, as: type, delegate: progress.map(UploadProgressDelegate.init))
    }
}

/// Прогресс отправки тела запроса (фото в чате показывает, сколько ушло).
private final class UploadProgressDelegate: NSObject, URLSessionTaskDelegate {
    let onProgress: @Sendable (Double) -> Void
    init(_ onProgress: @escaping @Sendable (Double) -> Void) { self.onProgress = onProgress }

    func urlSession(_ session: URLSession, task: URLSessionTask, didSendBodyData bytesSent: Int64,
                    totalBytesSent: Int64, totalBytesExpectedToSend: Int64) {
        guard totalBytesExpectedToSend > 0 else { return }
        onProgress(min(1, Double(totalBytesSent) / Double(totalBytesExpectedToSend)))
    }
}

/// Маркер для запросов без тела ответа (DELETE / logout).
struct EmptyResponse: Decodable {}

private extension String {
    func trimmingPrefixSlash() -> String {
        hasPrefix("/") ? String(dropFirst()) : self
    }
}

/// Полный URL файла, который бэкенд отдаёт относительной ссылкой.
func fileURL(_ path: String?) -> URL? {
    guard let path = path, !path.isEmpty else { return nil }
    if path.hasPrefix("http://") || path.hasPrefix("https://") {
        guard let url = URL(string: path) else { return nil }
        // iOS (ATS) не грузит http с внешнего хоста: ссылки своего сервера переводим на https.
        if url.scheme == "http", let base = URL(string: AppConfig.apiBaseURL), base.scheme == "https", url.host == base.host,
           var parts = URLComponents(url: url, resolvingAgainstBaseURL: false) {
            parts.scheme = "https"
            return parts.url ?? url
        }
        return url
    }
    return URL(string: AppConfig.apiBaseURL + (path.hasPrefix("/") ? String(path.dropFirst()) : path))
}
