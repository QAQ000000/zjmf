<style>
.dots {
cursor: pointer;
width: 15px;
height: 15px;
border-radius: 50%;
border: 1px solid #fff;
position: absolute;
top: 6px;
left: 6px;
}

.on_color {
background-color: #3fbf70;
}

.ing_color {
background-color: #f5f5f5;
}

.off_color {
background-color: #e31519;
}

.unknown_color {
background-color: #c0c0c0;
}

.error_color {
background-color: #959799;
}

.not_support_color {
background-color: #2d2d2d;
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
max-width: auto !important;
min-width: auto !important;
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
color: #999999;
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
  max-width: 200px;
  min-width: 200px;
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
</style>
