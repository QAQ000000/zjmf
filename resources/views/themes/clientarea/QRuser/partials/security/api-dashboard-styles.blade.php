<style>
.api-apply {
width: 80%;
height: 600px;
border: 1px solid #ccc;
display: flex;
justify-content: center;
align-items: center;
flex-direction: column;
}

.api-apply img {
width: 200px;
height: 200px;
}

.api-apply-center {
display: flex;
justify-content: center;
align-items: center;
}

.api-apply h4 {
padding-top: 10px;
}

.api-apply .agree {
padding-top: 10px;
}
.need-bind-phone-certify{
margin-top:10px
}
.need-bind-phone-certify a{
text-decoration-line: underline !important;
margin-left: 5px;
}
</style>
@include('theme::partials.security.api-activation')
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
border: 1px solid #eee;
margin-right: 10px;
flex: 1;
height: 102px;
min-width: 357px;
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
color: #333;
}

.api-manage-top-item-title {
font-size: 14px;
color: #8d8d8d;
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
color: #fff;
background: #108eff;
}

.api-manage-sub-title {
font-size: 14px;
font-weight: 700;
color: #333;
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
background: #fff;
padding: 30px 40px;
border-radius: 5px;
display: flex;
}
</style>
