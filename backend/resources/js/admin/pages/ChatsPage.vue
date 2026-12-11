<template>
    <section class="chats" :class="{ opened: slug }">
        <aside class="chat-list">
            <div class="chips">
                <button class="btn" :class="tab === 'direct' ? 'btn-primary' : 'btn-secondary'" @click="switchTab('direct')">Личные</button>
                <button class="btn" :class="tab === 'groups' ? 'btn-primary' : 'btn-secondary'" @click="switchTab('groups')">Общие</button>
                <button class="btn" :class="tab === 'archive' ? 'btn-primary' : 'btn-secondary'" @click="switchTab('archive')">Архив</button>
            </div>
            <ErrorText v-if="!slug" :message="error" />
            <p v-if="notice && !slug" role="status" class="notice">{{ notice }}</p>
            <ul class="list selectable">
                <li v-for="c in chats" :key="c.slug" :class="{ selected: c.slug === slug }" @click="open(c)" @keydown.enter="open(c)" tabindex="0">
                    <div class="strong">{{ c.title }}</div>
                    <div class="muted small">{{ c.preview || c.username || (tab === 'direct' ? 'Нет сообщений' : c.messages + ' сообщ.') }}</div>
                </li>
                <li v-if="chats.length === 0" class="muted">Чатов пока нет</li>
            </ul>
        </aside>

        <div class="chat-view">
            <ErrorText v-if="slug && !action" :message="error" />
            <p v-if="notice && slug" role="status" class="notice">{{ notice }}</p>
            <template v-if="slug">
                <header class="chat-head">
                    <button class="btn mobile-back" @click="open(null)">← К списку</button>
                    <h2>{{ title }}</h2>
                    <button v-if="canModerate" class="btn btn-secondary" @click="menu = !menu" :aria-expanded="menu">Действия</button>
                </header>
                <div v-if="menu && canModerate" class="chat-actions">
                    <button v-if="tab !== 'archive'" class="btn" @click="confirm('clear')">Очистить</button>
                    <button v-if="tab === 'groups'" class="btn" @click="confirm('archive')">Очистить и архивировать</button>
                    <button class="btn danger-action" @click="confirm('delete')">Удалить чат</button>
                </div>
                <div ref="log" class="chat-log">
                    <p v-if="!messages.length" class="muted">{{ tab === 'archive' ? 'Чат в архиве. История очищена.' : 'Нет сообщений' }}</p>
                    <div v-for="m in messages" :key="m.id" class="msg" :class="{ admin: m.admin, system: m.system }">
                        <div class="msg-meta small muted">
                            {{ m.author }} · {{ m.time }}<span v-if="m.private"> · лично</span>
                        </div>
                        <div v-if="m.reply" class="msg-reply small">
                            <span class="strong">{{ m.reply.author }}</span>
                            <span class="muted"> {{ m.reply.text }}</span>
                        </div>
                        <div v-if="images(m).length" class="msg-images" :class="{ multi: images(m).length > 1 }">
                            <a v-for="a in images(m)" :key="a.id" :href="a.url" target="_blank" rel="noopener">
                                <img :src="a.url" :alt="a.name || 'Фото'" loading="lazy">
                            </a>
                        </div>
                        <div v-for="a in voices(m)" :key="a.id" class="msg-voice">
                            <audio :src="a.url" controls preload="none" />
                            <span v-if="a.duration" class="small muted">{{ a.duration }}</span>
                        </div>
                        <a v-for="a in files(m)" :key="a.id" class="msg-file" :href="a.url" target="_blank" rel="noopener">
                            📎 {{ a.name || 'Файл' }}<span v-if="a.size" class="small muted"> · {{ a.size }}</span>
                        </a>
                        <div v-if="m.text" class="msg-text">{{ m.text }}</div>
                    </div>
                </div>
                <form v-if="tab !== 'archive'" class="reply" @submit.prevent="send">
                    <textarea v-model="draft" class="input" rows="2" maxlength="4000" placeholder="Ответ от администратора" />
                    <button class="btn btn-primary" :disabled="!draft.trim() || busy">Отправить</button>
                </form>
            </template>
            <p v-else class="muted">Выберите чат в списке</p>
        </div>
        <Modal v-if="action && canModerate" :title="actionTitle" @close="cancel">
            <strong>{{ title }}</strong>
            <p>{{ action === 'delete' ? 'Чат и вся переписка исчезнут у всех участников.' : action === 'archive' ? 'Все сообщения будут удалены. Чат останется в архиве админки и исчезнет у участников.' : 'Все сообщения и вложения будут удалены у всех участников. Чат останется доступен для новых сообщений.' }} Восстановление невозможно.</p>
            <ErrorText :message="error" />
            <div class="dialog-actions">
                <button class="btn" :disabled="busy" @click="cancel">Отмена</button>
                <button class="btn danger-action" :disabled="busy" @click="moderate">{{ actionTitle }}</button>
            </div>
        </Modal>
    </section>
</template>

<script>
import { api, session } from '../api';
import Modal from '../components/Modal.vue';
import ErrorText from '../components/ErrorText.vue';

export default {
    name: 'ChatsPage',
    components: { ErrorText, Modal },
    computed: {
        canModerate() {
            return session.features.chat_moderation;
        },
        actionTitle() {
            return { delete: 'Удалить чат', archive: 'Архивировать', clear: 'Очистить сообщения' }[this.action];
        },
    },
    data() {
        return {
            tab: 'direct',
            menu: false, action: null, notice: '', version: 0,
            chats: [],
            slug: null,
            title: '',
            messages: [],
            draft: '',
            busy: false,
            error: '',
            timer: null,
        };
    },
    mounted() {
        this.loadList();
        this.timer = setInterval(() => {
            if (this.slug && this.tab !== 'archive' && !this.busy) this.loadMessages(false);
        }, 15000);
    },
    beforeUnmount() {
        clearInterval(this.timer);
    },
    methods: {
        images(m) {
            return (m.attachments || []).filter((a) => a.kind === 'image');
        },
        voices(m) {
            return (m.attachments || []).filter((a) => a.kind === 'voice');
        },
        files(m) {
            return (m.attachments || []).filter((a) => a.kind !== 'image' && a.kind !== 'voice');
        },
        async loadList() {
            try {
                const path = this.tab === 'direct' ? '/chats/direct' : '/chats/groups';
                const tab = this.tab;
                const res = await api('GET', path + (tab === 'archive' ? '?archived=1' : ''));
                if (tab === this.tab) this.chats = res.data;
            } catch (e) {
                this.error = e.message;
            }
        },
        switchTab(tab) {
            if (this.busy) return;
            this.open(null);
            this.chats = [];
            this.tab = tab;
            this.loadList();
        },
        open(chat) {
            if (this.busy) return;
            this.version++;
            this.slug = chat?.slug ?? null;
            this.title = chat?.title ?? '';
            this.messages = [];
            this.draft = '';
            this.notice = '';
            this.error = '';
            this.menu = false;
            if (chat && this.tab !== 'archive') this.loadMessages(true);
        },
        confirm(action) {
            this.error = '';
            this.action = action;
        },
        cancel() {
            if (!this.busy) this.action = null;
        },
        async moderate() {
            if (this.busy) return;
            this.busy = true;
            const action = this.action;
            this.version++;
            try {
                await api('POST', `/chats/${this.slug}/moderate`, { action });
                this.messages = [];
                if (action !== 'clear') this.slug = null;
                this.notice = { clear: 'Переписка очищена', archive: 'Чат перемещён в архив', delete: 'Чат удалён' }[action];
                this.action = null;
                this.error = '';
                this.draft = '';
                this.menu = false;
                await this.loadList();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
        async loadMessages(scroll) {
            const version = ++this.version;
            try {
                const res = await api('GET', `/chats/${this.slug}/messages`);
                if (version !== this.version) return;
                this.messages = res.data;
                if (scroll) this.$nextTick(() => this.scrollDown());
            } catch (e) {
                if (version !== this.version) return;
                this.error = e.message;
            }
        },
        async send() {
            this.busy = true;
            this.error = '';
            try {
                await api('POST', `/chats/${this.slug}/messages`, { body: this.draft.trim() });
                this.draft = '';
                await this.loadMessages(true);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },
        scrollDown() {
            const log = this.$refs.log;
            if (log) log.scrollTop = log.scrollHeight;
        },
    },
};
</script>
