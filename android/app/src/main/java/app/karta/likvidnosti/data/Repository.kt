package app.karta.likvidnosti.data

import app.karta.likvidnosti.BuildConfig
import app.karta.likvidnosti.data.api.AddAdminBody
import app.karta.likvidnosti.data.api.AdminDto
import app.karta.likvidnosti.data.api.ChangeEmailBody
import app.karta.likvidnosti.data.api.ChangePasswordBody
import app.karta.likvidnosti.data.api.ChangePhoneBody
import app.karta.likvidnosti.data.api.ChatItemDto
import app.karta.likvidnosti.data.api.ChatSectionDto
import app.karta.likvidnosti.data.api.ConfirmBody
import app.karta.likvidnosti.data.api.EmailBody
import app.karta.likvidnosti.data.api.InstrumentDto
import app.karta.likvidnosti.data.api.InstrumentsBody
import app.karta.likvidnosti.data.api.LoginBody
import app.karta.likvidnosti.data.api.YandexExchangeBody
import app.karta.likvidnosti.data.api.ChatAttachmentDto
import app.karta.likvidnosti.data.api.MessageBody
import app.karta.likvidnosti.data.api.MessagesResponse
import app.karta.likvidnosti.data.api.MessageDto
import app.karta.likvidnosti.data.api.MessageQuoteDto
import app.karta.likvidnosti.data.api.Network
import app.karta.likvidnosti.data.api.NotificationsBody
import app.karta.likvidnosti.data.api.ParticipantDto
import app.karta.likvidnosti.data.api.ProfileBody
import app.karta.likvidnosti.data.api.ProfileResponse
import app.karta.likvidnosti.data.api.ReactBody
import app.karta.likvidnosti.data.api.RegisterBody
import app.karta.likvidnosti.data.api.ReportDto
import app.karta.likvidnosti.data.api.RecoveryCheckBody
import app.karta.likvidnosti.data.api.ResetBody
import app.karta.likvidnosti.data.api.UserProfileDto
import app.karta.likvidnosti.data.api.BillingCardDto
import app.karta.likvidnosti.data.api.SubscriptionBody
import app.karta.likvidnosti.data.api.SubscriptionDto
import app.karta.likvidnosti.data.api.TokenResponse
import app.karta.likvidnosti.data.api.UserDto
import app.karta.likvidnosti.data.api.apiCall
import app.karta.likvidnosti.data.api.DocumentDto
import app.karta.likvidnosti.push.Push
import okhttp3.MultipartBody

/** Полный URL файла, который бэкенд отдаёт относительной ссылкой. */
fun fileUrl(path: String?): String? {
    if (path.isNullOrEmpty()) return null
    if (path.startsWith("http://") || path.startsWith("https://")) return path
    val base = BuildConfig.API_BASE_URL.removeSuffix("/")
    return base + path
}

/**
 * Единый доступ к API (аналог frontend/src/api). Все методы suspend,
 * ошибки приходят как ApiException.
 */
object Repository {
    private val api get() = Network.api

    private suspend fun applyToken(resp: TokenResponse): UserDto? {
        TokenStore.token = resp.token
        if (resp.user?.isBlocked == true) {
            TokenStore.setBlockedFor(resp.token, true)
            return resp.user
        }
        Session.setCurrent(resp.user)
        Push.syncToken()
        return resp.user
    }

    // --- Авторизация ---
    suspend fun login(identifier: String, password: String): UserDto? =
        apiCall { applyToken(api.login(LoginBody(identifier, password))) }

    /** Вход через Яндекс: одноразовый code из karta://auth меняется на токен. */
    suspend fun yandexExchange(code: String, verifier: String): UserDto? =
        apiCall { applyToken(api.yandexExchange(YandexExchangeBody(code, verifier))) }

    suspend fun register(email: String, phone: String, password: String) =
        apiCall { api.register(RegisterBody(email, phone, password)) }

    suspend fun confirmRegistration(email: String, code: String): UserDto? =
        apiCall { applyToken(api.confirmRegistration(ConfirmBody(email, code))) }

    suspend fun resendRegistration(email: String) =
        apiCall { api.resendRegistration(EmailBody(email)) }

    suspend fun requestRecovery(email: String) =
        apiCall { api.requestRecovery(EmailBody(email)) }

    /** Проверка кода из письма без смены пароля (шаг 2 восстановления). */
    suspend fun checkRecoveryCode(email: String, code: String) =
        apiCall { api.checkRecoveryCode(RecoveryCheckBody(email, code)) }

    suspend fun resetPassword(email: String, password: String, code: String): UserDto? =
        apiCall { applyToken(api.resetPassword(ResetBody(email, password, code))) }

    suspend fun logout() {
        try {
            Push.unregisterCurrent()
            apiCall { api.logout() }
        } finally {
            TokenStore.token = null
            Session.clear()
        }
    }

    /** Документы из админки (соглашение и др.). Пустой список — приложение покажет встроенный текст. */
    suspend fun documents(): List<DocumentDto> = apiCall { api.documents().data ?: emptyList() }

    // --- Отчёты ---
    suspend fun reports(
        instrument: String? = null,
        instruments: String? = null,
        period: String? = null,
        from: String? = null,
        to: String? = null,
        status: String? = null,
        search: String? = null,
    ): List<ReportDto> =
        apiCall {
            val inst = if (instrument == "all") null else instrument
            api.reports(inst, instruments, period, from, to, status, search).data ?: emptyList()
        }

    suspend fun report(id: Long): ReportDto? = apiCall { api.report(id).data }

    suspend fun statuses(admin: Boolean = false): List<InstrumentDto> = apiCall {
        (if (admin) api.adminStatuses() else api.statuses()).data.orEmpty()
    }

    suspend fun instruments(): List<InstrumentDto> = apiCall { api.instruments().data ?: emptyList() }

    // --- Профиль ---
    suspend fun profile(): ProfileResponse = apiCall { api.profile() }

    suspend fun updateProfile(name: String, username: String?) =
        apiCall { api.updateProfile(ProfileBody(name = name, username = username)) }

    suspend fun uploadAvatar(part: MultipartBody.Part): UserDto? =
        apiCall { api.uploadAvatar(listOf(part)).data }

    suspend fun removeAvatar() =
        apiCall { api.removeAvatar() }

    suspend fun syncInstruments(keys: List<String>): List<InstrumentDto> =
        apiCall { api.syncInstruments(InstrumentsBody(keys)).instruments }

    suspend fun updateNotifications(all: Boolean? = null, byInstrument: Boolean? = null) =
        apiCall { api.updateNotifications(NotificationsBody(all, byInstrument)) }

    // --- Подписка ---
    suspend fun subscription(): SubscriptionDto? = apiCall { api.subscription().data }

    suspend fun updateSubscription(autoPay: Boolean? = null, paymentMethod: String? = null) =
        apiCall { api.updateSubscription(SubscriptionBody(autoPay, paymentMethod)) }

    suspend fun billingCard(): BillingCardDto = apiCall { api.billingCard() }
    suspend fun bindCard(): String = apiCall { api.bindCard().confirmationUrl }
    suspend fun unbindCard() = apiCall { api.unbindCard() }

    suspend fun joinReportChat(id: Long) = apiCall { api.joinReportChat(id) }

    suspend fun leaveChat(slug: String) = apiCall { api.leaveChat(slug) }
    suspend fun markChatRead(slug: String) = apiCall { api.markChatRead(slug) }

    // --- Аккаунт ---
    suspend fun changeEmail(email: String) = apiCall { api.changeEmail(ChangeEmailBody(email)) }
    suspend fun changePhone(phone: String) = apiCall { api.changePhone(ChangePhoneBody(phone)) }
    suspend fun changePassword(password: String, confirm: String, current: String?) =
        apiCall { api.changePassword(ChangePasswordBody(password, confirm, current)) }

    // --- Сообщество ---
    suspend fun chats(): List<ChatSectionDto> = apiCall { api.chats().data ?: emptyList() }
    /** `after` — только сообщения новее этого id (тихая догрузка, пока чат открыт). */
    suspend fun messages(slug: String, after: Long? = null): MessagesResponse = apiCall { api.messages(slug, after) }
    suspend fun sendMessage(slug: String, body: String, replyTo: Long? = null, clientId: String? = null): MessageDto? =
        apiCall { api.sendMessage(slug, MessageBody(body, replyTo, clientId)).data }
    suspend fun sendMessageAttachment(slug: String, parts: List<MultipartBody.Part>): MessageDto? =
        apiCall { api.sendMessageMultipart(slug, parts).data }
    suspend fun reactMessage(slug: String, id: Long, emoji: String): MessageDto? =
        apiCall { api.reactMessage(slug, id, ReactBody(emoji)).data }
    /** Закрепить/открепить; возвращает все закрепы чата по порядку. */
    suspend fun pinMessage(slug: String, id: Long): List<MessageQuoteDto> =
        apiCall { api.pinMessage(slug, id).let { it.pins ?: listOfNotNull(it.pinned) } }
    /** forAll = true — «Удалить у всех», иначе «Удалить у меня» (скрыть только для себя). */
    suspend fun deleteMessage(slug: String, id: Long, forAll: Boolean = true) =
        apiCall { api.deleteMessage(slug, id, if (forAll) "all" else "me") }
    suspend fun chatMembers(slug: String, query: String): List<ParticipantDto> =
        apiCall { api.chatMembers(slug, query).data ?: emptyList() }
    suspend fun participants(slug: String): List<ParticipantDto> =
        apiCall { api.participants(slug).data ?: emptyList() }
    suspend fun chatAttachments(slug: String, kind: String): List<ChatAttachmentDto> =
        apiCall { api.chatAttachments(slug, kind).data ?: emptyList() }
    suspend fun userProfile(id: Long): UserProfileDto? = apiCall { api.userProfile(id).data }

    // --- Админка ---
    suspend fun admins(): List<AdminDto> = apiCall { api.admins().data ?: emptyList() }
    suspend fun addAdmin(email: String, name: String? = null): AdminDto? =
        apiCall { api.addAdmin(AddAdminBody(email, name)).data }
    suspend fun removeAdmin(id: Long) = apiCall { api.removeAdmin(id) }

    suspend fun createReport(parts: List<MultipartBody.Part>): ReportDto? =
        apiCall { api.createReport(parts).data }
    suspend fun updateReport(id: Long, parts: List<MultipartBody.Part>): ReportDto? =
        apiCall { api.updateReport(id, parts).data }
    suspend fun deleteReport(id: Long) = apiCall { api.deleteReport(id) }

    suspend fun updateChat(slug: String, parts: List<MultipartBody.Part>): ChatItemDto? =
        apiCall { api.updateChat(slug, parts).data }
}
