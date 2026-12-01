<?php

namespace Tests\Feature;

use App\Models\{BookingRequest,Cms,Property};
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaymentCopyRuntimeTest extends TestCase
{
    public function test_magic_payment_handlers_share_copy_scope_and_use_saved_processing_text(): void
    {
        $page=Cms::firstOrCreate(['seo_url'=>'magic-link-payment'],['name'=>'Complete payment','templete'=>'magic-link-payment','publish'=>'published']);
        $page->update(['ui_labels'=>json_encode(['script_msg_005'=>'Choose proof method','script_msg_006'=>'Proof Stripe unavailable','payment_processing_label'=>'Proof payment processing','payment_redirecting_label'=>'Proof redirect saved'])]);
        $property=Property::findOrFail(1);
        $property->setAttribute('stripe_publish_key','pk_test_local_stub');
        $html=view('front.static.magic-link-payment',['cms'=>$page,'property'=>$property,'booking'=>BookingRequest::findOrFail(1),'enabledGateways'=>['stripe']])->render();
        preg_match_all('~<script\b[^>]*>([\s\S]*?)</script>~',$html,$scripts);
        $script=collect($scripts[1])->first(fn($value)=>str_contains($value,'var systemCopyData'));
        $this->assertNotNull($script);
        // Execute the real rendered handlers with inert DOM/payment adapters. No
        // request is sent: the Stripe adapter deliberately leaves tokenization pending.
        $harness=<<<'JS'
const vm=require('vm'); const fs=require('fs'); const source=JSON.parse(fs.readFileSync(0,'utf8')).script;
function run(mode,configured){
  let click;
  const button={textContent:'Pay',style:{},addEventListener:(name,fn)=>{if(name==='click')click=fn;},setAttribute(){},removeAttribute(){},getAttribute(key){return key==='data-paypal-url'?'/local-redirect':'';}};
  const error={textContent:'',style:{}}, cardError={textContent:''}, cardArea={style:{}};
  const form={checkValidity:()=>true,reportValidity(){},querySelector:(selector)=>selector.includes('_token')?{value:'local-token'}:mode?{value:mode}:null,querySelectorAll:()=>[]};
  const window={history:{pushState(){}},location:{href:'http://localhost/local-payment',replace(){},reload(){}},addEventListener(){}};
  if(configured) window.Stripe=()=>({elements:()=>({create:()=>({mount(){},on(){}})}),createToken:()=>new Promise(()=>{})});
  const document={getElementById:id=>({'magic-link-form':form,'magic-link-submit':button,'magic-link-error':error,'stripe-card-area':cardArea,'stripe-card-errors':cardError}[id]||null),addEventListener(){}};
  vm.runInNewContext(source,{window,document,confirm:()=>false},{timeout:1000});
  if(typeof click!=='function')throw new Error('Payment click handler was not registered');
  click({preventDefault(){}});
  return {error:error.textContent,button:button.textContent,destination:window.location.href};
}
process.stdout.write(JSON.stringify([run(null,false),run('stripe',false),run('stripe',true),run('paypal',false)]));
JS;
        $process=new Process(['node','-e',$harness]);
        $process->setInput(json_encode(['script'=>$script]));
        $process->setTimeout(10);
        $process->run();
        $this->assertTrue($process->isSuccessful(),$process->getErrorOutput());
        $states=json_decode($process->getOutput(),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame('Choose proof method',$states[0]['error']);
        $this->assertSame('Proof Stripe unavailable',$states[1]['error']);
        $this->assertSame('Proof payment processing',$states[2]['button']);
        $this->assertSame('Proof redirect saved',$states[3]['button']);
        $this->assertSame('/local-redirect',$states[3]['destination']);
    }

    public function test_checkout_gateway_processing_state_reads_the_native_copy_key(): void
    {
        $source=file_get_contents(resource_path('views/front/static/checkout.blade.php'));
        $this->assertStringContainsString('systemEscape((method === \'paypal\') ? systemCopy("script_msg_030") : systemCopy("script_msg_023"))',$source);
        $this->assertStringNotContainsString(": 'Processing…'",$source);
    }
}
