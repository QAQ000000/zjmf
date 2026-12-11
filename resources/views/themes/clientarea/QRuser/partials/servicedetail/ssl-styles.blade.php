<style>
.seeInformationDiv {
  margin: 10px 0px;
}

.signContract-modal-dialog {
  max-width: 900px;
  margin: 1.75rem auto;
}

.contractfirstParty {
  display: flex;
  padding: 0px 70px;
}

.contractfirstPartyDiv div {
  height: 30px;
}

.contractfirstPartyDivTwo {
  margin-left: 100px;
}

.select_Div {
  display: flex;
  justify-content: flex-end;
}



.enclosure {
  padding: 0px 40px;
}

.cost {
  border-top: 1px solid #eff2f7;
  border-left: 1px solid #eff2f7;
  border-right: 1px solid #eff2f7;
  width: 100%;
  height: 40px;
  line-height: 40px;
}

#signature {
  width: 100%;
  display: flex;
  justify-content: center;
}

.signatureCanvas {
  border: 1px dashed #000 !important;
}

.display {
  display: none;
}

.afc-update-name {
  cursor: pointer;
  color: #1890ff;
}



#afcContent .control-label {
  margin-bottom: 0;
  text-align: right;
}

#recipientInfoContent .control-label {
  margin-bottom: 0;
  text-align: right;
}

.afc-modal-tip {
  color: #929292;
  margin-bottom: 10px;
}

@media screen and (max-width: 768px) {
  .contractfirstParty {
display: block;
  }

  .contractfirstPartyDivTwo {
margin-left: 0px;
  }

  .select_Div {
display: block;
  }

  #afcContent .control-label {
margin-bottom: 0;
text-align: left;
  }
}

.defualt-add-tag {
  background: #b0d4f6;
  color: #fff;
  color: #fff !important;
  border-radius: 5px;
}





.qr-ssl-section {
  padding: 20px;
  background: var(--qr-color-surface-muted, #eff2f7);
  color: var(--qr-color-text, #333);
}

.qr-ssl-section + .qr-ssl-section {
  margin-top: 20px;
}

.ssl_p{
font-size: 16px;font-weight: bold;color: var(--qr-color-heading, #333);padding-left: 12px;
}

.sslStatus{
height: 116px;
background: linear-gradient(270deg, #000000 0%, #F8F8FB 0%, #3D63FF 0%, #4D83FF 100%);
}
.sslStatusOne{
display: flex;align-items: center;
padding-left: 20px;
justify-content: space-between;
}
.sslStatusOnediv{
  display: flex;align-items: center;
}
.sslStatusOnedivTwo{
  padding-right:50px;
}
.sslStatusOnediv>div:first-child>div{
width: 55px;height: 53px;background: #F8F8FB;border-radius: 10px;
display: flex;align-items: center;justify-content: center;
}
.sslStatusOne_status{
margin: 0px  20px;
}
.sslStatusTwo{
display: flex;
align-items: center;
}
.sslStatusTwo>div:first-child{
border-left:1px solid rgba(255, 255, 255, 0.25);
border-right:1px solid rgba(255, 255, 255, 0.25);
padding: 5px 0px 5px 20px;
width: 230px;
}
.sslStatusTwo>div:last-child{
border-right:1px solid rgba(255, 255, 255, 0.25);
padding: 5px 0px 5px 20px;
width: 230px;
}
.sslStatusTwoDiv>div:first-child{
margin-bottom: 5px;
font-size: 14px;
color: #A3BCFF;
}
.sslStatusTwoDiv>div:last-child{
font-size: 16px;
color: #FFFFFF;
}
.sslStatusThree{
padding-right: 20px;
}
.sslStatusThree>.btn{
background: #6F87FC;
box-shadow: 2px 2px 9px rgba(0, 28, 144, 0.15);
opacity: 1;
border-radius: 4px;
color: #fff;
border: 1px solid #6F87FC;
padding-left:15px;
padding-right:15px;
}
.ssl_operations{
text-align: right;
}
@media screen and (max-width: 768px) {
  .sslStatus {
height: 100% !important;
  }
  .sslStatusOne{
  padding: 0px;
  }
  .sslStatusOnedivTwo{
padding-right:0px !important;
  }
  .ssl_operations{
  text-align: left !important;
  }
  .ssl_domain{
  margin: 15px 0px;
  }
  .ssl_detailDiv>div{
padding-left: 0px !important;
}
  .d-j-a-center-operation{
display: block !important;
  }
  .td_width{
/* max-width: auto !important; */
/* min-width: auto !important; */
width:auto !important;
  }
  .label-text-right{
text-align: left !important;
  }
  .sslIssueDiv{
height: auto !important;
  }
}
.ssl_orderDetail{
display: flex;
}
.ssl_orderDetail>label{
color: var(--qr-color-muted, #999);
max-width: 100px;
min-width: 100px;
text-align: right;
}
.ssl_detailDiv>div{
padding-left: 20px;
}

.stepDiv{
margin:30px 15px;

}
.step{
padding: 5px 25px 30px;
border-left: 1px solid #EFEFFF;
position: relative;
}
.step>.yuan{
width: 30px;
height: 30px;
border-radius: 50%;
text-align: center;
line-height: 28px;
left: -15px;
border:1px solid;
top: 0px;
position: absolute;
}
.stepContent_text{
margin:10px 0px;
}
.stepNoborder{
border-color: #fff;
}
.ssl-dialog-tip>div{
color: #006EFF;
height: 32px;
display: flex;
align-items: center;
background: #F3F8FF;
opacity: 1;
}
.ssl-more-operations li a{
  color: #212529;
  padding: .35rem 0.5rem;
}
.d-j-a-center {
  display: flex;
  justify-content: center;
  align-items: center;
  flex-flow: wrap;
}
.verification-method{
  display: flex;
  width: 60%;
}
.verification-method>div{
  width:50%;height: 34px;border:1px solid #D1D6DD;
  text-align: center;
  line-height: 32px;
  font-size: 12px;
}
.verification-method>div:first-child{
  border-radius: 3px 0px 0px 3px;
}
.verification-method>div:last-child{
  border-radius: 0px 3px 3px 0px;
  border-left: 0px;
}
.poitner {
  cursor: pointer;
}
.v-active{
  background: #6064FF;
  color: #fff;
}
.d-j-a-center-operation{
  display: flex;
}
#v-operation-text{
  margin-bottom: 20px;
  background: #eff2f7;
  padding: 5px 0px;
  font-weight: bold;
}
#v-operation-text-two{
  margin-bottom: 20px;
  background: #eff2f7;
  padding: 5px 0px;
  font-weight: bold;
}
.td_width{
  /* max-width: 200px; */
  /* min-width: 200px; */
  width:200px;
  text-align: center;
}
#file-table{
  display: none;
}
.issueCsrDiv{
  display: flex;
  align-items: center;
}
.issueCsrDiv >div{
  display: flex;
  align-items: center;
}
.issueCsrDiv >div>span{
  margin-left: 10px;
}
.issueCsrDiv >div>input{
  width: 16px;
  height: 16px;
}
.issueCsrDiv div:last-child{
  margin-left: 20px;
}
.issueContactsDiv{
  display: flex;
  align-items: center;
}
.issueContactsDiv>input{
  width: 16px;
  height: 16px;
}
.verificationDiv .d-j-a-center>label:before{
  content: '*';
  color: red;
}
.redStar:before{
  content: '*';
  color: red;
}
.red_label:before{
  content: '*';
  color: red;
}
.label-text-right{
  text-align: right;
}
.sslIssueDiv{
  overflow-y: auto;
  height: 450px;
  overflow-x: hidden;
}
/* 未完成步骤 */
.sslIncompleteStep > .yuan {
  border-color: #999999;
  background: #fff;
  color: #999999;
}
.sslIncompleteStep > .stepContent {
  color: #999999;
}
.sslIncompleteStep  .btn-ssl-b{
  color: #999999;
  background-color: #fff;
  border-color: #EFEFFF;
}
.sslIncompleteStep  .btn-ssl{
  color: #999999;
  background-color: #fff;
  border-color: #EFEFFF;
}
/* 当前步骤 */
.sslCurrentStep > .yuan{
  background: #6064FF;
  border-color:#6064FF;
  color: #fff;
}
.sslCurrentStep  .btn-ssl-b{
  color: #fff;
  background-color: #6064ff;
  border-color: #6064ff;
}
.sslCurrentStep  .btn-ssl{
  border:1px solid #6064FF;color: #6064FF;
}
/* 已完成步骤 */
.sslCompletedStep  > .yuan {
  background: #DFE0FF;
  border-color: #DFE0FF;
  color: #fff;
}
.sslCompletedStep  >.stepContent{
  color: #999;
}

#showDomain{
  color:#426dff;display: flex;align-items: center;
}
#showDomain span:first-child {
  display: inline-block;font-size: 24px;width: 26px;height: 26px;border: 1px solid #426dff;line-height: 22px;text-align: center;border-radius: 50%;
}
#showDomain span:last-child{
  margin-left: 5px;
}
#hideDomain{
  display: none;
  color:#999999;align-items: center;
}
#hideDomain span:first-child{
  display: inline-block;font-size: 24px;width: 26px;height: 26px;border: 1px solid #999999;line-height: 22px;text-align: center;border-radius: 50%;
}
#hideDomain span:last-child{
  margin-left: 5px;
}

/* ssl证书待验证 */
.status-verifiy_active{
  color: #fff;
  background-color: #fca426 !important;
  border-color: #fca426 !important;
  padding: 5px 10px !important;
}
/* ssl证书即将过期 */
.status-overdue_active{
  color: #fff;
  background-color: #6064FF !important;
  border-color: #6064FF !important;
  padding: 5px 10px !important;
}
/* ssl证书已签发 */
.status-issue_active{
  color: #fff;
  background-color: #3FBF70 !important;
  border-color: #3FBF70 !important;
  padding: 5px 10px !important;
}
/* ssl证书未付款 */
.status-pending{
  color: #fff;
  background-color: #EE6161 !important;
  border-color: #EE6161 !important;
  padding: 5px 10px !important;
}
/* ssl证书未使用 */
.status-active{
  color: #fff;
  background-color: #67A4FF !important;
  border-color: #67A4FF !important;
  padding: 5px 10px !important;
}
.borderRed{
  border-color:red;
}
#ipdomainNames:hover {
color: #FCA426
  }
  </style>
