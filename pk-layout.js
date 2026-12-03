(function(){
  const params=new URLSearchParams(location.search);
  const box=document.getElementById('pkOverlay');
  if (!box) return;
  const isPreview=params.get('preview')==='1';
  const key=params.get('k')||'';
  function applyLayout(layout){
    if (!layout) return;
    box.style.left=layout.x+'px';
    box.style.top=layout.y+'px';
    box.style.width=layout.width+'px';
    box.style.height=layout.height+'px';
    box.style.transform='none';
  }
  async function sync(){
    try{
      const url=isPreview?'pk-progress.php':'pk-status.php?k='+encodeURIComponent(key);
      const response=await fetch(url,{cache:'no-store'});
      if(!response.ok)return;
      const data=await response.json();
      applyLayout(data.layout||data.battle?.layout);
    }catch(error){}
  }
  sync();
  if(!isPreview)setInterval(sync,2000);
})();
