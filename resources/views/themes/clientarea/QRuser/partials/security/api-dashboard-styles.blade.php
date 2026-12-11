<style>
p {
margin-bottom: 0px;
}

.api-manage-top {
display: flex;
justify-content: space-around;
flex-wrap: wrap;
}

.api-manage-top-item {
border: 1px solid var(--qr-color-border, #eee);
margin-right: 10px;
flex: 1;
height: 102px;
min-width: min(357px, calc(100% - 10px));
margin-bottom: 10px;
overflow: hidden;
padding: 10px;
}

.flex-between {
display: flex;
justify-content: space-between;
align-items: center;
}

.api-manage-top-item .img {
width: 56px;
height: 56px;
border-radius: 50%;
}

.flex {
display: flex;
align-items: center;
}

.flex-col {
display: flex;
flex-direction: column;
padding-left: 20px;
}

.mt-10 {
margin-top: 10px;
}

.api-manage-top-item-value {
font-size: 30px;
color: var(--qr-color-heading, #333) !important;
}

.api-manage-top-item-title {
font-size: 14px;
color: var(--qr-color-muted, #526176);
}

.ml-10 {
margin-left: 10px;
}

.api-charts-top {
display: flex;
justify-content: space-between;
margin-top: 20px;
flex-wrap: wrap;
}

.date-select-item {
padding: 3px 5px;
margin-right: 5px;
cursor: pointer;
}

.date-select-item-active {
color: var(--qr-color-on-primary, #fff);
background: var(--qr-color-primary, #245bd8);
}

.api-manage-sub-title {
font-size: 14px;
font-weight: 700;
color: var(--qr-color-heading, #333) !important;
}

.mb-10 {
margin-bottom: 10px;
}

th {
font-size: 13px;
}

td {
font-size: 12px;
}

.api-manage-modal {
width: 100%;
height: 100%;
background: rgba(0, 0, 0, 0.2);
position: fixed;
top: 0;
left: 0;
overflow-y: hidden;
display: none;
justify-content: center;
align-items: center;
}

.api-manage-modal-title {
width: 340px;
height: 120px;
background: var(--qr-color-surface, #fff);
color: var(--qr-color-text, #1d2939);
padding: 30px 40px;
border-radius: 5px;
display: flex;
}
</style>
