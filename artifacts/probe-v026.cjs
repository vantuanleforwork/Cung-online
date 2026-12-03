// Verify the production Veo films and complete donation entry in Chrome.
const fs=require('node:fs'),path=require('node:path'),os=require('node:os'),http=require('node:http');
const {spawn}=require('node:child_process'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..'),out=path.join(root,'artifacts');fs.mkdirSync(out,{recursive:true});
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'cung-dragon-')),errors=[];
const wait=ms=>new Promise(r=>setTimeout(r,ms));
const server=http.createServer((req,res)=>{
 const name=decodeURIComponent(new URL(req.url,'http://localhost').pathname).slice(1);
 if(!/^(?:[\w-]+\.(?:js|mjs|css|html)|vendor\/three\.module\.min\.js|assets\/cinematic-v026\/(?:rong|gai)\.mp4)$/.test(name)){res.writeHead(404);res.end();return}
 const file=path.join(root,name);if(!fs.existsSync(file)){res.writeHead(404);res.end();return}
 res.setHeader('Content-Type',(/\.(?:mjs|js)$/.test(name))?'text/javascript':name.endsWith('.css')?'text/css':name.endsWith('.mp4')?'video/mp4':'text/html');res.end(fs.readFileSync(file));
});
let child,ws;
(async()=>{
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 child=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless','--no-first-run','--no-default-browser-check','--autoplay-policy=no-user-gesture-required','--remote-debugging-port=0',`--user-data-dir=${tmp}`,'about:blank'],{windowsHide:true,stdio:'ignore'});
 let port;for(let i=0;i<100;i++){try{port=fs.readFileSync(path.join(tmp,'DevToolsActivePort'),'utf8').split('\n')[0];break}catch{await wait(100)}}
 assert(port,'Chrome started');
 const targets=await(await fetch(`http://127.0.0.1:${port}/json/list`)).json();
 ws=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise(r=>ws.addEventListener('open',r,{once:true}));
 let id=0;const pending=new Map();
 ws.addEventListener('message',e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(m.error):p.resolve(m.result)}else if(m.method==='Runtime.exceptionThrown')errors.push(m.params.exceptionDetails.text)});
 const send=(method,params={})=>new Promise((resolve,reject)=>{const n=++id;pending.set(n,{resolve,reject});ws.send(JSON.stringify({id:n,method,params}))});
 const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,awaitPromise:true,returnByValue:true});if(r.exceptionDetails)throw Error(JSON.stringify(r.exceptionDetails));return r.result.value};
 await send('Runtime.enable');await send('Page.enable');
 await send('Emulation.setDeviceMetricsOverride',{width:1280,height:720,deviceScaleFactor:1,mobile:false});
 await send('Page.navigate',{url:`http://127.0.0.1:${server.address().port}/overlay.html?preview=1&motion=1`});

 for(let i=0;i<100;i++){if(await evaluate('!!globalThis.CungCinema'))break;await wait(100)}

 await evaluate('CungCinema.configure({2:{src:"assets/cinematic-v026/rong.mp4",audio:"embedded"},3:{src:"assets/cinematic-v026/gai.mp4",audio:"embedded"}})');
 for(const tier of [2,3]){
 const meta=await evaluate('(async()=>{const e=await CungCinema.prepare('+tier+');return {width:e.video.videoWidth,height:e.video.videoHeight,duration:e.video.duration}})()');console.log(tier,meta);
 const png=await evaluate('(async()=>{const e=await CungCinema.prepare('+tier+'),v=e.video;v.currentTime=2;await new Promise(r=>v.addEventListener("seeked",r,{once:true}));const c=document.createElement("canvas");c.width=960;c.height=540;c.getContext("2d").drawImage(v,0,0,960,540);return c.toDataURL().split(",")[1]})()');fs.writeFileSync(path.join(out,'new-video-'+tier+'.png'),Buffer.from(png,'base64'));
 try{console.log('audio',await evaluate('(async()=>{const e=await CungCinema.prepare('+tier+'),a=new AudioContext(),b=await a.decodeAudioData(await(await fetch(e.src)).arrayBuffer());await a.close();return {channels:b.numberOfChannels,duration:b.duration}})()'))}catch(e){console.log('Audio decode failed',String(e))}
 }
 await send('Browser.close').catch(()=>{});
})().catch(e=>{console.error(e);process.exitCode=1}).finally(()=>{ws?.close();child?.kill();server.close()});
