<?php
namespace Tests\Feature;

use App\Http\Middleware\InjectPmsWidget;
use App\Models\Pms\PmsRoom;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PmsWidgetQuoteRuntimeTest extends TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        set_time_limit(0);
        $app->booting(static function (): void {
            // A stale remote disable must not suppress standalone PMS boot.
            Cache::put('pms_runtime_ok', false, 86400);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_standalone_boot_registers_widget_webhooks_and_schedule_despite_stale_disable(): void
    {
        $this->assertFalse(Cache::get('pms_runtime_ok'));
        $this->assertContains(InjectPmsWidget::class, $this->app['router']->getMiddlewareGroups()['web']);
        $aliases = $this->app['router']->getMiddleware();
        $this->assertSame(\App\Http\Middleware\VerifyHostawayWebhookToken::class, $aliases['hostaway.webhook']);
        $this->assertSame(\App\Http\Middleware\VerifyLodgifyWebhookSignature::class, $aliases['lodgify.webhook']);
        $this->assertSame(\App\Http\Middleware\VerifyGuestyWebhookSignature::class, $aliases['guesty.webhook']);
        $this->assertSame(\App\Http\Middleware\VerifyHostfullyWebhookToken::class, $aliases['hostfully.webhook']);
        $this->assertSame(\App\Http\Middleware\VerifyCronToken::class, $aliases['cron.token']);
        $commands = array_map(fn ($event) => $event->command, $this->app->make(Schedule::class)->events());
        foreach (['pms:sync-all', 'pms:sync-calendars', 'pms:sync-property-metadata',
            'lodgify:sync-rates', 'bookings:recover-pms-failed', 'guesty:warm-token',
            'payments:charge-scheduled', 'payments:retry-pms-sync', 'pms:sync-reviews',
            'pms:reconcile-calendar', 'pms:reconcile-calendar --full'] as $expected) {
            $this->assertTrue((bool) array_filter($commands, fn ($command) => str_contains($command, $expected)), $expected);
        }
    }

    public function test_linked_quote_never_uses_native_rate_when_pms_widget_is_unavailable(): void
    {
        $room = PmsRoom::create(['pms_source' => 'hostaway', 'pms_property_id' => '212730',
            'pms_room_id' => '212730', 'name' => 'Quote fixture', 'seo_url' => 'quote-fixture', 'status' => 'true', 'currency' => 'USD']);
        DB::table('properties')->where('id', 1)->update(['pms_source' => 'hostaway', 'pms_room_id' => $room->id,
            'api_pms' => null, 'api_id' => null, 'standard_rate' => 249, 'seo_url' => 'quote-fixture']);
        $html = $this->get('/stay/quote-fixture')->assertOk()->getContent();
        preg_match('/<script>\s*\(function \(\) \{\s*const widget = document.getElementById\(\'booking-widget\'\);[\s\S]*?<\/script>/', $html, $matches);
        $source = preg_replace('/^<script>|<\/script>$/', '', $matches[0]);
        $this->assertStringContainsString('window.PMS_WIDGET = ', $html);
        preg_match('/window.PMS_WIDGET = (\{[^\n]*\});/', $html, $config);
        $harness = <<<'JS'
const vm=require('vm'),fs=require('fs'),assert=require('assert'),input=JSON.parse(fs.readFileSync(0,'utf8'));
async function run(config){
 const requests=[],els={};
 for(const id of ['booking-widget','widget-check-in','widget-check-out','widget-adults','widget-children','widget-breakdown','widget-error','widget-next-btn'])els[id]={value:'',dataset:{propertyId:1,propertySlug:'quote-fixture'},listeners:{},style:{},addEventListener(name,fn){this.listeners[name]=fn;}};
 els['widget-check-in'].value='2026-12-03';els['widget-check-out'].value='2026-12-04';els['widget-adults'].value='1';
 const window={PMS_WIDGET:config,location:{search:'',pathname:'/stay/quote-fixture',hash:''}};
 const document={getElementById:id=>els[id]||null,createElement:()=>({set textContent(v){this.innerHTML=v;}})};
 vm.runInNewContext(input.source,{window,document,URLSearchParams,setTimeout:fn=>fn(),clearTimeout(){},fetch:async(url,opts)=>{requests.push({url,payload:JSON.parse(opts.body)});return {json:async()=>({ok:true,currency:'USD',line_items:[{label:'1 night',amount:217}],total:217,optional_items:[]})};}});
 await new Promise(resolve=>setImmediate(resolve));return {requests,els};
}
(async()=>{
 const blocked=await run(undefined);assert.equal(blocked.requests.length,0,'disabled or unavailable PMS must never request native249 quote');assert.equal(blocked.els['widget-next-btn'].disabled,true);assert.match(blocked.els['widget-error'].textContent,/Live pricing is currently unavailable/);
 const live=await run(input.config);assert.equal(live.requests.length,1);assert.match(live.requests[0].url,/\/pms-quote$/);assert.equal(live.requests[0].payload.room_id,input.roomId);assert.equal(live.requests[0].payload.checkin,'2026-12-03');assert.match(live.els['widget-breakdown'].innerHTML,/217\.00/);assert.doesNotMatch(live.els['widget-breakdown'].innerHTML,/249/);assert.equal(live.els['widget-next-btn'].disabled,false);
 process.stdout.write('quote runtime passed');
})().catch(e=>{console.error(e);process.exit(1);});
JS;
        $process = new Process(['node', '-e', $harness]);
        $process->setInput(json_encode(['source' => $source, 'config' => json_decode($config[1], true), 'roomId' => $room->id]));
        $process->setTimeout(10);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertSame('quote runtime passed', $process->getOutput());
    }
}
