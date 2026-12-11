<style>
.qr-verified-tutorial {
    padding: 20px;
    border: 1px solid var(--qr-color-border, #ddd);
    border-radius: var(--qr-radius-control, 8px);
    background: var(--qr-color-surface, #f9f9f9);
    color: var(--qr-color-text, #444);
    font: 16px/1.6 Arial, sans-serif;
}

.qr-verified-tutorial .qr-verified-tutorial-lead {
    font-size: 18px;
}

.qr-verified-tutorial h3 {
    font-size: 20px;
    color: var(--qr-color-heading, #333) !important;
}

.qr-verified-tutorial .text-danger {
    color: var(--qr-color-danger, #b42318) !important;
}

.verified_not_certified :is(.not_certified_title, .type-title) {
    color: var(--qr-color-heading, #333);
}

.verified_not_certified :is(.not_certified_text, .type-desc) {
    color: var(--qr-color-muted, #70757d);
}

.verified_not_certified .type-item {
    border-color: var(--qr-color-border, #eff2f7);
    background-color: var(--qr-color-surface-muted, transparent);
    color: var(--qr-color-text, #333);
}

.verified_not_certified .type-info i {
    color: var(--qr-color-link, #007bfc) !important;
}

.explanation {
width: 100%;
height: 150px;
background-color: var(--qr-color-surface-muted, #f5f6f7);
color: var(--qr-color-text, #444);
display: flex;
justify-content: space-around;
align-items: center;
}
.explanation_msg {
width: 175px;
height: 85px;
line-height: 24px;
}
.downloadTemplate{
cursor: pointer;
color: var(--qr-color-link, #169bd5);
font-size:12px;
padding-top: 5px;
}
.custom-file-label::after{
content: '浏览' !important
}
</style>
