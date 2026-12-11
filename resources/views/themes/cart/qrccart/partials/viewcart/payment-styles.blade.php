<style>
.list-inline-item .icon {
width: 2rem;
height: 2rem;
}

.social-list-item {
border: none;
}
</style>



<style>
.checkboxDiv{
width: 50%;
border-radius: var(--qr-radius-control, .25rem);
height: var(--qr-control-height, 40px);
display: flex;
align-items: center;
padding-left:10px;
border: 1px solid var(--qr-color-border, #fff);
}
.checkboxSelect{
border-color: var(--qr-color-focus, #007bfc);
}
@media screen and (max-width: 755px) {
.checkboxDiv {
width: 100% !important;
}
.checkDiv{
display:block !important;
}
}
.payType {
cursor: pointer;
}

.payType.active,
.payType:hover {
border-color: var(--qr-color-focus, #2948df) !important;
}

.new-user {
display: none;
}

.fas {
cursor: pointer;
}

.number {
width: 50px;
}

.remarksInput::placeholder{
color: var(--qr-color-muted, #cacaca);
}
</style>
