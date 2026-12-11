<style>
.qr-ticket-thread {
    background-color: var(--qr-color-background, #f4f5f8);
}

.qr-ticket-thread .ticket-reply.admin .post-by {
    border-radius: var(--qr-radius-card, 12px) var(--qr-radius-card, 12px) 0 0;
    background-color: var(--qr-color-surface-muted, #f6faff);
}

.qr-ticket-status {
    --qr-ticket-status-accent: var(--qr-color-control-border, #a8b7cb);
    border-inline-start: 3px solid var(--qr-ticket-status-accent);
    background-color: var(--qr-color-surface-muted, #f0f4f9);
    background-color: color-mix(in srgb, var(--qr-color-surface-muted, #f0f4f9) 85%, var(--qr-ticket-status-accent));
    color: var(--qr-color-text, #1d2939);
}

.ticket-actions .qr-button i {
    color: inherit !important;
}

.qr-ticket-attachment {
    color: var(--qr-color-text, #1d2939);
}

.qr-ticket-attachment::file-selector-button {
    margin-inline-end: var(--qr-space-2, 8px);
    padding: 4px 8px;
    border: 1px solid var(--qr-color-control-border, #a8b7cb);
    border-radius: var(--qr-radius-sm, 6px);
    background-color: var(--qr-color-surface-muted, #f0f4f9);
    color: var(--qr-color-text, #1d2939);
    cursor: pointer;
}

.qr-ticket-attachment::file-selector-button:hover {
    background-color: var(--qr-color-surface-hover, #edf3ff);
}

.qr-ticket-cancel.qr-button,
.qr-ticket-form .form-control-label,
#ticketReplyContainer .form-control-label {
    color: var(--qr-color-text, #1d2939) !important;
}

.qr-ticket-start .os-main {
    border-color: var(--qr-color-border, #d6dadf);
    color: var(--qr-color-text, #333);
}

.qr-ticket-start :is(.os-chat__textarea-box, .os-text--weak),
.qr-ticket-start .os-message__smart-push .os-text.desc p {
    color: var(--qr-color-muted, #526176) !important;
}

.qr-ticket-start .os-message__smart-push {
    background-color: var(--qr-color-surface-muted, #f2f5f7) !important;
}

.qr-ticket-start .os-message__smart-push__header {
    border-color: var(--qr-color-border, #d6dadf);
}

.qr-ticket-start :is(.os-menu__item > a:hover, .os-menu__item.is-active > a) {
    background: var(--qr-color-accent, #eaf0ff) !important;
}

.qr-ticket-start :is(.os-menu__item > a:hover .os-text, .os-menu__item.is-active .os-text),
.qr-ticket-start .os-tag :is(.os-text, i) {
    color: var(--qr-color-link, #245bd8) !important;
}

.qr-ticket-start .os-tag {
    border-color: var(--qr-color-control-border, #a8b7cb) !important;
    background: var(--qr-color-accent, #eaf0ff) !important;
}

.qr-theme[data-theme="dark"] .qr-ticket-start :is(.os-icon-logo, .os-icon-badge-normal, .os-icon-refresh) {
    filter: invert(1) hue-rotate(180deg);
}
</style>
