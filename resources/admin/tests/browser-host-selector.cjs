const assert = require('node:assert/strict');
const {writeFile, mkdir} = require('node:fs/promises');
const path = require('node:path');
const {parseArgs} = require('node:util');
const {chromium} = require('playwright');
const {startSite} = require('./browser.cjs');
const {fixtures} = require('./browser-patches.cjs');
const host = id => ({id, name: 'Synthetic host ' + id, type: 'Cloud', domainstatus: {name: 'Active',color: '#159570'}});
async function main() {
    const {values} = parseArgs({options:{candidate:{type:'string'},output:{type:'string'}}});
    assert.ok(values.candidate);assert.ok(values.output);
    const site = await startSite(path.resolve(values.candidate),false);
    site.reportSuccess();site.release();
    const browser=await chromium.launch({executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE});
    const results=[];
    try {
        for (const size of [1000,11112,50000]) {
            const flow='hosts-'+size;
            let releaseOld;
            site.flows.set(flow,{authenticated:true,fixtures:{
                'GET common/host_list':({query})=>{
                    assert.equal(query.selector,'1');assert.equal(query.uid,'71');
                    const keyword=query.keywords || '';
                    const selected=host(Number(query.hid));
                    const top=Math.min(size,Number(query.before_id || size+1)-1);
                    const ids=keyword.startsWith('#') ? [Number(keyword.slice(1))].filter(id=>id>0&&id<=size)
                        : keyword==='Missing' ? [] : Array.from({length:Math.min(50,top)},(_,i)=>top-i);
                    const data={status:200,host_list:ids.map(host),selected_host:selected,page_size:50,
                        has_more:!keyword&&top>50,next_before_id:!keyword&&top>50?ids.at(-1):null};
                    if(keyword==='Older')return new Promise(resolve=>{releaseOld=()=>resolve({...data,host_list:[host(2)]});});
                    return data;
                },
                'GET clients_services':({query})=>{
                    const response=fixtures['GET clients_services']();
                    response.data.hostid=Number(query.hostselect || 1);
                    response.data.host_data.id=response.data.hostid;
                    return response;
                },
                'POST provision/default':()=>({status:200,data:{status:'process'}}),
            }});
            const context=await browser.newContext({viewport:{width:1440,height:900}});
            await context.addCookies([{name:'admin_fixture',value:flow,url:site.url}]);
            await context.addInitScript(()=>{
                if(sessionStorage.getItem('selector_seeded'))return;
                const user={id:1,user_login:'Fixture administrator',user_nickname:'Fixture administrator'};
                const navigation={presentation:'sidebar',target:'internal'};
                const menu=[{navigation,id:10,title:'Fixture',url:'/annual-statistics',list:[{navigation,id:101,title:'Annual',url:'/annual-statistics'}]}];
                for(const [key,value]of Object.entries({token:'fixture-token',menuList:JSON.stringify(menu),userInfo:JSON.stringify(user),
                    common:JSON.stringify({company_name:'Fixture',admin:user.user_login,config:{},rule:[],sale:[]}),
                    showAside:'true',activeNav:JSON.stringify(menu[0].list),zjmf_lang_type:'CN',zjmf_lang_file_name:'zh',zjmf_lang_country_imgUrl:'country/CN.png'}))localStorage.setItem(key,value);
                sessionStorage.setItem('USERINNERID','71');sessionStorage.setItem('USERINNER',JSON.stringify({customerStr:'#71-Fixture',currencyId:1,developer:false,showPromanPlan:false}));
                sessionStorage.setItem('FLAGINFO',JSON.stringify({id:71,username:'Fixture'}));sessionStorage.setItem('selector_seeded','1');
                window.hostSelectorVm=()=>{let vm=document.querySelector('.admin-host-selector')?.__vue__;while(vm&&vm.$options.name!=='AdminHostSelector')vm=vm.$parent;return vm;};
                window.selectorLongTasks=[];
                new PerformanceObserver(list=>window.selectorLongTasks.push(...list.getEntries().map(e=>({start:e.startTime,duration:e.duration})))).observe({type:'longtask',buffered:true});
            });
            const external=[];const origin=new URL(site.url).origin;
            await context.route('**/*',route=>{if(new URL(route.request().url()).origin===origin)return route.continue();external.push(route.request().url());return route.abort();});
            const page=await context.newPage();page.setDefaultTimeout(15000);
            const errors=[];page.on('pageerror',e=>errors.push(e.message));
            try {
                const started=Date.now();
                await page.goto(site.url+'#/customer-view/product-innerpage?id=71&hid=1');
                await page.waitForFunction(()=>window.hostSelectorVm()?.options.length===51);
                const enterMs=Date.now()-started;
                const selector=page.locator('.admin-host-selector');
                const calls=()=>site.calls.filter(c=>c.flow===flow);
                assert.equal(calls().filter(c=>c.endpoint==='GET clients_services').length,1);
                assert.equal(calls().filter(c=>c.endpoint==='GET common/host_list').length,1);
                await selector.click();
                await page.getByRole('button',{name:'加载更多',exact:true}).click();
                await page.waitForFunction(n=>window.hostSelectorVm().options.some(h=>h.id===n-50),size);
                assert.equal(await selector.evaluate(()=>window.hostSelectorVm().options.length),51);
                await page.getByRole('button',{name:'上一批',exact:true}).click();
                await page.waitForFunction(n=>window.hostSelectorVm().options.some(h=>h.id===n),size);
                const input=selector.locator('input');
                await input.fill('Older');await input.press('End');
                await page.waitForResponse(response=>response.url().includes('keywords=Older'),{timeout:1000}).catch(()=>{});
                // The deferred old search must reach the fixture before the new query.
                assert.ok(releaseOld);
                await input.fill('#7');await input.press('End');
                await page.waitForFunction(()=>window.hostSelectorVm().rows[0]?.id===7);
                releaseOld();
                await page.waitForTimeout(100);
                assert.equal(await selector.evaluate(()=>window.hostSelectorVm().rows[0].id),7);
                await page.locator('.el-select-dropdown:visible .el-select-dropdown__item').filter({hasText:'#7-Synthetic host 7'}).click();
                await page.waitForURL('**hid=7');
                await page.waitForFunction(()=>window.hostSelectorVm()?.selected?.id===7);
                assert.equal(calls().filter(c=>c.endpoint==='GET clients_services'&&c.query.hostselect==='7').length,1);
                assert.equal(calls().filter(c=>c.endpoint==='GET common/host_list'&&c.query.hid==='7').length,1);
                // Refreshing the same page toggles its v-if form and must stay bounded too.
                const refresh=await page.evaluate(async()=>{let vm=window.hostSelectorVm();while(vm&&!vm.getData)vm=vm.$parent;const start=performance.now();await vm.getData();await vm.$nextTick();return performance.now()-start;});
                await page.waitForFunction(()=>window.hostSelectorVm()?.selected?.id===7);
                const peakOptions=await selector.evaluate(()=>window.hostSelectorVm().options.length);
                await selector.evaluate(el=>{let vm=el.__vue__;while(vm&&!vm.getPowerStatusCycle)vm=vm.$parent;vm.getPowerStatusCycle();});
                await page.waitForResponse(response=>response.url().includes('provision/default'));
                const leave=await page.evaluate(async()=>{
                    const selector=window.hostSelectorVm();
                    let vm=selector;while(vm&&!vm.getPowerStatusCycle)vm=vm.$parent;
                    window.oldHostVm=vm;
                    vm.$options.beforeDestroy.push(function(){this._selectorDestroyStart=performance.now();});
                    (vm.$options.destroyed ||= []).push(function(){window.oldHostDestroyMs=performance.now()-this._selectorDestroyStart;});
                    const start=performance.now();
                    await vm.$router.push('/annual-statistics');
                    await vm.$nextTick();
                    await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
                    return {start,wall_ms:performance.now()-start,destroyed:vm._isDestroyed};
                });
                await page.waitForFunction(()=>window.oldHostVm._isDestroyed);
                const statuses=calls().filter(c=>c.endpoint==='POST provision/default').length;
                await page.waitForTimeout(2300);
                assert.equal(calls().filter(c=>c.endpoint==='POST provision/default').length,statuses);
                assert.equal(await page.evaluate(()=>window.oldHostVm.PowerStatusTimer),null);
                const tasks=await page.evaluate(start=>window.selectorLongTasks.filter(e=>e.start>=start),leave.start);
                assert.deepEqual(errors,[]);assert.deepEqual(external,[]);
                results.push({candidates:size,enter_ms:enterMs,max_options:peakOptions,leave_wall_ms:leave.wall_ms,
                    refresh_ms:refresh,destroy_ms:await page.evaluate(()=>window.oldHostDestroyMs),leave_long_tasks:tasks,post_leave_poll_requests:0,requests:calls().map(c=>({endpoint:c.endpoint,query:c.query}))});
            } catch (error) {
                console.error(JSON.stringify({size, errors, unmatched:site.unmatched, calls:site.calls.slice(-12), dom:await page.evaluate(()=>({url:location.href,text:document.body.innerText.slice(0,1200),selects:[...document.querySelectorAll('.admin-host-selector')].map(el=>({name:el.__vue__?.$options.name,rows:el.__vue__?.rows?.length,options:el.__vue__?.options?.length}))}))}));
                throw error;
            } finally {if(releaseOld)releaseOld();await context.close();}
        }
        assert.deepEqual(site.unexpected,[]);assert.deepEqual(site.unmatched,[]);
        await mkdir(path.dirname(path.resolve(values.output)),{recursive:true});
        await writeFile(values.output,JSON.stringify(results,null,2)+'\n');
        console.log('PASS built admin host selector: 1k/11112/50k, bounded options, paging, late search, real route remount, single detail initialization and stopped polling');
        console.log(JSON.stringify(results.map(({requests,...row})=>row)));
    } finally {await browser.close();await site.close();}
}
if(require.main===module)main().catch(error=>{console.error(error);process.exitCode=1;});
