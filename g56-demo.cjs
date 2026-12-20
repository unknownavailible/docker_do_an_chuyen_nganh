const {chromium}=require('playwright'),assert=require('node:assert/strict'),{pathToFileURL}=require('url');
(async()=>{
const browser=await chromium.launch({headless:true,executablePath:process.env.LOCALAPPDATA+'/ms-playwright/chromium_headless_shell-1248/chrome-headless-shell-win64/chrome-headless-shell.exe'});
try{
for(const width of [1200,375,320]){
const p=await browser.newPage({viewport:{width,height:720}});p.setDefaultTimeout(2000);
const errors=[];p.on('pageerror',e=>errors.push(e.message));p.on('request',r=>{if(!r.url().startsWith('file:'))errors.push(r.url())});
await p.goto(pathToFileURL('kanban-g5-6-demo.html').href);
for(const lang of ['vi','en']){
if(lang==='en')await p.click('#lang');
assert.equal(await p.locator('.task').count(),4);
assert(await p.isVisible('#receipt'));
await p.locator('.task').first().press('Enter');assert(await p.isVisible('dialog'));await p.keyboard.press('Escape');
await p.selectOption('#user','2');assert.equal(await p.locator('.task').count(),3);assert(!await p.isVisible('#receipt'));
assert.match(await p.innerText('#role'),/Trưởng nhóm|Team leader/);
await p.fill('#search','du lieu');assert.equal(await p.locator('.task').count(),1);
await p.selectOption('#board','20');assert.equal(await p.locator('.task').count(),1);assert.match(await p.innerText('#role'),/Thành viên|Member/);
await p.selectOption('#board','10');await p.selectOption('#user','6');assert.equal(await p.locator('.task').count(),0);assert(await p.isVisible('#empty'));
await p.selectOption('#user','4');assert.equal(await p.locator('.task').count(),1);assert(await p.isVisible('#receipt'));
await p.selectOption('#user','1');await p.selectOption('#group','-1');
assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
assert.deepEqual(errors,[]);console.log('PASS offline '+width+' '+lang);
}
await p.close();
}
}finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});