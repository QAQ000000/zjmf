const assert = require('node:assert/strict');
const path = require('node:path');
const {writeFile,mkdir} = require('node:fs/promises');
const {parseArgs} = require('node:util');
const {chromium} = require('playwright');
const {startSite} = require('./browser.cjs');
const ok = fields => ({status:200,...fields});
async function main() {
    const {values}=parseArgs({options:{candidate:{type:'string'},output:{type:'string'},'expect-clamp':{type:'boolean',default:false}}});
    assert.ok(values.candidate);assert.ok(values.output);
    const site=await startSite(path.resolve(values.candidate),false);
    site.reportSuccess();site.release();
    let limit='0.00',reject=true,holdSummary=false,releaseSummary;
    const summary=()=>ok({invoices:{id:970026,uid:2,username:'Synthetic customer',type:'product',surplus:limit,
        subtotal:limit,sub:limit,credit:'0.00',credit_zh:'¥0.00',status:'Unpaid',status_zh:{name:'Unpaid',color:''},payment:'Synthetic gateway',
        create_time:1700000000,due_time:1700000000,paid_time:0,notes:'',pay_amount:'¥0.00',use_credit_limit:0},
        invoice_items:[],accounts:[],exists_pay:{credit:{is_pay:0},credit_limit:{is_pay:0}}});
    const flow='bill-manual-entry';
    site.flows.set(flow,{authenticated:true,fixtures:{
        'GET invoice/summary/970026':()=>holdSummary?new Promise(resolve=>{releaseSummary=()=>{holdSummary=false;resolve(summary());};}):summary(),
        'GET invoice/option_page/970026':()=>ok({id:970026,pay_status:{Unpaid:{name:'Unpaid',color:''}},invoice:{id:970026,create_time:1700000000,due_time:1700000000,payment:'fixture',status:'Unpaid'}}),
        'GET invoice/addpay_page/970026':()=>ok({id:970026,surplus:limit}),
        'GET invoice/log_list':()=>ok({data:[]}),
        'GET invoice/invoce_email':()=>ok({email:[]}),
        'GET common/get_getways':()=>ok({gateway:[{name:'fixture',title:'Synthetic gateway'}]}),
        'POST invoice/addpay':({body})=>{
            if (values['expect-clamp']) return ok({status:400,msg:'入账金额必须大于0'});
            assert.equal(body.amount,'12.34');
            assert.equal(Number(body.id),970026);
            assert.equal(body.gateway,'fixture');
            assert.ok(Number(body.pay_time)>0&&Number(body.pay_time)<1e11,'Existing request client converts milliseconds to seconds');
            if(reject){reject=false;return ok({status:400,msg:'Synthetic payment rejected'});}
            limit='7.66';return ok({msg:'Synthetic payment accepted'});
        },
    }});
    const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    const context=await browser.newContext({viewport:{width:1440,height:1000}});
    await context.addCookies([{name:'admin_fixture',value:flow,url:site.url}]);
    await context.addInitScript(()=>{
        window.billDetailVm=()=>{let vm=document.querySelector('.content')?.__vue__;while(vm&&!vm.newPayHandleClick)vm=vm.$parent;return vm;};
        if(sessionStorage.getItem('bill_fixture_seed'))return;
        const user={id:1,user_login:'Fixture administrator',user_nickname:'Fixture administrator'};
        const navigation={presentation:'sidebar',target:'internal'};
                const menu=[{navigation,id:10,title:'Fixture',url:'/annual-statistics',list:[{navigation,id:101,title:'Annual',url:'/annual-statistics'}]}];
        for(const [key,value]of Object.entries({token:'fixture-token',menuList:JSON.stringify(menu),userInfo:JSON.stringify(user),
            common:JSON.stringify({company_name:'Fixture',admin:user.user_login,config:{},rule:[],sale:[]}),
            showAside:'true',activeNav:JSON.stringify(menu[0].list),zjmf_lang_type:'CN',zjmf_lang_file_name:'zh',zjmf_lang_country_imgUrl:'country/CN.png'}))localStorage.setItem(key,value);
        sessionStorage.setItem('bill_fixture_seed','1');
    });
    const external=[],errors=[];
    const origin=new URL(site.url).origin;
    await context.route('**/*',route=>{if(new URL(route.request().url()).origin===origin)return route.continue();external.push(route.request().url());return route.abort();});
    const page=await context.newPage();page.setDefaultTimeout(10000);page.on('pageerror',error=>errors.push(error.message));
    const calls=()=>site.calls.filter(c=>c.flow===flow&&c.endpoint==='POST invoice/addpay');
    const result={};
    try {
        await page.goto(site.url+'#/bill-detail?id=970026&uid=2');
        const open=page.getByRole('button',{name:'手动入账',exact:true});
        await open.click();
        const dialog=page.locator('.el-dialog__wrapper:visible').filter({has:page.locator('form')});
        // The first form input is amount in both the old InputNumber and new Input.
        const input=dialog.locator('form input').first();
        await input.fill('12.34');
        const confirm=dialog.getByRole('button',{name:'确定',exact:true});
        await confirm.click();
        if(values['expect-clamp']) {
            await page.waitForTimeout(100);
            result.old_blurred_amount=await input.inputValue();
            assert.equal(result.old_blurred_amount,'0');
            console.log('PASS reproduced old zero-surplus amount clamping on confirm');
        } else {
            await dialog.getByText('该账单当前无待入账金额，请先核对账单项目与金额。',{exact:true}).first().waitFor();
            assert.equal(await input.inputValue(),'12.34');assert.equal(calls().length,0);
            result.zero_surplus_keeps_amount=await input.inputValue();
            await dialog.getByRole('button',{name:'取消',exact:true}).click();
            await page.waitForTimeout(300);
            limit='20.00';await page.reload();await open.click();
            await input.fill('21.25');await confirm.click();
            await dialog.getByText('入账金额不能超过待入账金额 20.00',{exact:true}).waitFor();
            assert.equal(await input.inputValue(),'21.25');assert.equal(calls().length,0);
            await input.fill('12.34');
            holdSummary=true;
            await page.evaluate(()=>{window.summaryRefresh=window.billDetailVm().getBilldSummary();});
            const until=Date.now()+5000;while(!releaseSummary){assert.ok(Date.now()<until);await page.waitForTimeout(10);}
            releaseSummary();await page.evaluate(()=>window.summaryRefresh);
            assert.equal(await input.inputValue(),'12.34');
            await page.evaluate(()=>window.billDetailVm().addpayPage());
            assert.equal(await input.inputValue(),'12.34');
            await confirm.click();
            await page.getByText('Synthetic payment rejected',{exact:true}).waitFor();
            assert.equal(await dialog.isVisible(),true);assert.equal(await input.inputValue(),'12.34');assert.equal(calls().length,1);
            await confirm.click();
            await page.getByText('Synthetic payment accepted',{exact:true}).waitFor();
            await dialog.waitFor({state:'hidden'});
            assert.equal(calls().length,2);
            assert.deepEqual(calls().map(c=>c.body.amount),['12.34','12.34']);
            result.retried_amounts=calls().map(c=>c.body.amount);
            result.zero_and_over_limit_posts=0;
            result.refreshed_draft='12.34';
            console.log('PASS built manual payment: zero bill, over limit, blur/confirm, concurrent refreshes, rejected draft and exact successful retry');
        }
        assert.deepEqual(errors,[]);assert.deepEqual(external,[]);assert.deepEqual(site.unmatched,[]);assert.deepEqual(site.unexpected,[]);
        await mkdir(path.dirname(path.resolve(values.output)),{recursive:true});
        await writeFile(values.output,JSON.stringify({...result,posts:calls().map(c=>c.body),browser_errors:errors},null,2)+'\n');
    } catch(error){console.error(JSON.stringify({errors,unmatched:site.unmatched,calls:site.calls.slice(-12),text:await page.locator('body').innerText()}));throw error;}
    finally {if(releaseSummary)releaseSummary();await context.close();await browser.close();await site.close();}
}
if(require.main===module)main().catch(error=>{console.error(error);process.exitCode=1;});
