<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class AnalyticsTrackingRuntimeTest extends TestCase
{
    public function test_real_runtime_blocks_staging_delivers_once_to_the_selected_owner_and_excludes_private_fields(): void
    {
        $source = file_get_contents(base_path('../js/tracking.js'));
        $harness = <<<'JS'
const vm=require('vm'), fs=require('fs'), source=JSON.parse(fs.readFileSync(0,'utf8')).source;
function run(host,owner,enabled=true,live=true){
  const scripts=[], listeners={}, storage={};
  const config={enabled,live,page_location:'https://'+host+'/stay/{slug}',datalayer:true,ga4:{enabled:true,id:'G-TEST123',owner},meta:{enabled:true,id:'123456789',owner},gtm:{enabled:true,id:'GTM-TEST123'}};
  const payload={config,events:[{event:'page_view',page_path:'/stay/{slug}',page_location:'https://'+host+'/stay/{slug}'}]};
  const document={getElementById:()=>({textContent:JSON.stringify(payload)}),createElement:()=>({}),head:{appendChild:tag=>scripts.push(tag.src)},addEventListener:(name,fn)=>listeners[name]=fn};
  const window={location:{hostname:host,origin:'https://'+host,pathname:'/stay/condo-1'},localStorage:{getItem:k=>storage[k],setItem:(k,v)=>storage[k]=v}};
  const context={window,document,URL,Date,Number,JSON};
  vm.runInNewContext(source,context,{timeout:1000});
  vm.runInNewContext(source,context,{timeout:1000}); // shared head inclusion must not initialize twice
  if(window.vidaTracking){
    window.vidaTracking.track({event:'generate_lead',lead_type:'contact',email:'private@example.test',message:'secret free text',token:'secret-token'});
    window.vidaTracking.track({event:'purchase',ecommerce:{transaction_id:'booking-1',value:1000,currency:'USD',items:[{item_id:'1',quantity:1}],email:'private@example.test'}});
    window.vidaTracking.track({event:'purchase',ecommerce:{transaction_id:'booking-1',value:1000,currency:'USD',items:[{item_id:'1',quantity:1}]}});
    listeners['vida:gallery']({detail:{action:'open',index:1,total:4,message:'secret'}});
    listeners['vida:gallery']({detail:{action:'navigate',index:2,total:4}});
    listeners.click({target:{closest:()=>({href:'mailto:private@example.test?body=secret',matches:()=>false})}});
    listeners.click({target:{closest:()=>({href:'https://external.example.test/?token=secret',matches:()=>false})}});
    listeners.click({target:{closest:()=>({href:'https://'+host+'/#booking',matches:()=>true})}});
  }
  return {scripts,events:(window.dataLayer||[]).filter(v=>typeof v.event==='string'),meta:window.fbq?window.fbq.queue:[],commands:(window.dataLayer||[]).filter(v=>v[0]==='event').map(v=>Array.from(v))};
}
process.stdout.write(JSON.stringify({staging:run('staging.lavidabelize.com','website'),local:run('localhost','website'),forged:run('lavidabelize.com.example.test','website'),direct:run('lavidabelize.com','website'),gtm:run('www.lavidabelize.com','gtm'),disabled:run('lavidabelize.com','website',false),serverBlocked:run('lavidabelize.com','website',true,false)}));
JS;
        $process = new Process(['node','-e',$harness]);
        $process->setInput(json_encode(['source'=>$source]));
        $process->setTimeout(10);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $states = json_decode($process->getOutput(),true,512,JSON_THROW_ON_ERROR);
        foreach (['staging','local','forged','serverBlocked'] as $mode) {
            $this->assertSame([], $states[$mode]['scripts'], $mode);
            $this->assertSame([], $states[$mode]['meta'], $mode);
            $this->assertSame([], $states[$mode]['commands'], $mode);
            $this->assertSame(1, count(array_filter($states[$mode]['events'],fn($e)=>$e['event']==='purchase')));
        }
        $this->assertCount(3,$states['direct']['scripts']);
        $this->assertCount(1,$states['gtm']['scripts']);
        $this->assertStringContainsString('/gtm.js?', $states['gtm']['scripts'][0]);
        $this->assertSame([], $states['gtm']['meta']);
        $this->assertSame([], $states['gtm']['commands']);
        $this->assertSame([], $states['disabled']['scripts']);
        $this->assertSame([], $states['disabled']['events']);
        foreach ($states['direct']['commands'] as $command) {
            $this->assertSame('https://lavidabelize.com/stay/{slug}', $command[2]['page_location']);
            $this->assertSame('', $command[2]['page_referrer']);
        }
        $this->assertStringNotContainsString('private@example.test', json_encode($states));
        $this->assertStringNotContainsString('secret', json_encode($states));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='page_view'));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='purchase'));
        $this->assertCount(1,array_filter($states['direct']['meta'],fn($e)=>$e[0]==='trackSingle' && $e[1]==='123456789' && $e[2]==='PageView'));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='gallery_open'));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='gallery_navigate'));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='contact_click' && $e['contact_method']==='email'));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='outbound_click' && $e['link_domain']==='external.example.test'));
        $this->assertCount(1,array_filter($states['direct']['events'],fn($e)=>$e['event']==='booking_cta'));
        $this->assertCount(2,array_filter($states['direct']['meta'],fn($e)=>$e[0]==='trackSingle' && $e[2]==='Contact'));
    }
}
