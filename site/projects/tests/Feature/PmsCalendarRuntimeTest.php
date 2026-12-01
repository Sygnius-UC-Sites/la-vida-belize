<?php
namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class PmsCalendarRuntimeTest extends TestCase
{
    public function test_actual_inline_calendar_and_widget_share_initial_and_refreshed_availability(): void
    {
        $blade = file_get_contents(resource_path('views/front/static/property-detail.blade.php'));
        preg_match('/<script>\s*\(function \(\) \{\s*const ci = document.getElementById\(\'widget-check-in\'\);[\s\S]*?<\/script>/', $blade, $matches);
        $source = preg_replace('/^<script>|<\/script>$/', '', $matches[0]);
        $harness = <<<'JS'
const vm=require('vm'), fs=require('fs'), assert=require('assert');
const input=JSON.parse(fs.readFileSync(0,'utf8'));
class Element {
 constructor(){this.children=[];this.dataset={};this.attrs={};this.listeners={};this.value='';this.classList={add(){},toggle(){}};this.style={};}
 set textContent(v){this.text=v;this.children=[];} get textContent(){return this.text;}
 appendChild(e){this.children.push(e);} getAttribute(k){return this.attrs[k]||null;}
 setAttribute(k,v){this.attrs[k]=v;} addEventListener(k,f){(this.listeners[k]||=[]).push(f);}
 dispatchEvent(e){(this.listeners[e.type]||[]).forEach(f=>f(e));}
}
const elements={};for(const id of ['widget-check-in','widget-check-out','stayCalMonths','stayCalPrev','stayCalNext','stayCalPrompt'])elements[id]=new Element();
const initial={ok:true,start_date:'2026-12-01',end_date:'2027-06-01',max_date:'2027-01-01',blocked:['2026-12-02'],no_checkin:['2026-12-01','2026-12-09'],no_checkout:['2026-12-03','2026-12-10'],occupied_nights:['2026-12-01','2026-12-02','2026-12-09'],rates:{'2026-12-03':217,'2026-12-04':226},min_stay:1,min_stay_by_date:{'2026-12-04':2},currency:'USD'};
const ci=elements['widget-check-in'],co=elements['widget-check-out'];ci.attrs['data-availability']=JSON.stringify(initial);ci.attrs['data-blocked']=JSON.stringify(initial.blocked);
const document={readyState:'complete',getElementById:id=>elements[id]||null,createElement:()=>new Element(),querySelectorAll:()=>[],querySelector:()=>null};
class FakeDate extends Date{constructor(...args){super(...(args.length?args:['2026-12-01T12:00:00']));}}
const received=[],window={PMS_WIDGET:{roomId:2,availUrl:'/pms-availability'},VRDatepicker:{applyAvailability:(el,data)=>received.push(data)},addEventListener(){}};
const refreshed={...initial,blocked:['2026-12-02','2026-12-04'],occupied_nights:[...initial.occupied_nights,'2026-12-04'],rates:{'2026-12-03':333}};
const context={window,document,Date:FakeDate,HTMLButtonElement:function(){},HTMLDialogElement:function(){},innerWidth:1200,Event:class{constructor(type){this.type=type;}},CustomEvent:class{constructor(type,opts){this.type=type;this.detail=opts.detail;}},setTimeout:f=>f(),fetch:async()=>({json:async()=>refreshed}),console};
function cell(date){const all=[];const walk=e=>{if(e.dataset.date)all.push(e);e.children.forEach(walk);};walk(elements.stayCalMonths);return all.find(e=>e.dataset.date===date);}
function click(date){cell(date).dispatchEvent({type:'click'});}
(async()=>{
 vm.runInNewContext(input.source,context);
 assert.equal(cell('2026-12-01').disabled,true,'reserved arrival cannot be check-in');
 assert.equal(cell('2026-12-02').disabled,true);
 assert.equal(cell('2026-12-03').children[0].textContent,'$217');
 click('2026-12-04');assert.equal(ci.value,'2026-12-04');
 assert.equal(cell('2026-12-05').disabled,true,'per-arrival minimum enforced');
 assert.notEqual(cell('2026-12-06').disabled,true);
 click('2026-12-06');assert.equal(co.value,'2026-12-06');
 ci.value='';co.value='';ci.dispatchEvent({type:'change'});
 click('2026-12-03');assert.notEqual(cell('2026-12-09').disabled,true,'checkout before occupied night remains allowed');
 assert.equal(cell('2026-12-11').disabled,true,'cannot cross a single occupied night');
 vm.runInNewContext(input.widget,context);await new Promise(resolve=>setImmediate(resolve));
 assert.equal(received.length,2,'popup receives initial snapshot and live update');
 assert.equal(cell('2026-12-04').disabled,true,'inline observes same refreshed blocks');
 assert.equal(cell('2026-12-03').children[0].textContent,'$333','inline observes refreshed nightly rate');
 assert.equal(received[1].rates['2026-12-03'],333);
 elements.stayCalNext.dispatchEvent({type:'click'});assert.equal(cell('2027-01-02').disabled,true,'booking horizon enforced');
 const popupInput=new Element();popupInput.dataset.vrDatepicker='range-blocked';popupInput.classList.contains=()=>false;
 popupInput.attrs['data-blocked']=JSON.stringify(initial.blocked);popupInput.attrs['data-no-checkin']=JSON.stringify(initial.no_checkin);popupInput.attrs['data-no-checkout']=JSON.stringify(initial.no_checkout);popupInput.attrs['data-availability']=JSON.stringify(initial);
 let popup;const popupWindow={matchMedia:()=>({matches:false}),addEventListener(){}};
 const popupDocument={readyState:'loading',addEventListener(){},querySelectorAll:()=>[],querySelector:()=>null};
 function Picker(opts){this.opts=opts;this.listeners={};this.on=(name,fn)=>{this.listeners[name]=fn;};popup=this;}
 vm.runInNewContext(input.popup,{window:popupWindow,document:popupDocument,easepick:{create:Picker},Date:FakeDate,Event:context.Event,console});
 popupWindow.VRDatepicker.attach(popupInput);
 const day=s=>({format:()=>s});const locked=(end,start)=>popup.opts.LockPlugin.filter(day(end),start?[day(start)]:[]);
 assert.equal(locked('2026-12-09','2026-12-03'),false,'popup checkout before occupied night allowed');
 assert.equal(locked('2026-12-11','2026-12-03'),true,'popup rejects crossing single occupied night');
 assert.equal(locked('2027-01-02'),true,'popup respects booking horizon');
 assert.equal(popup.opts.LockPlugin.inseparable,false,'canonical occupancy replaces plugin interior restriction scan');
 const spanning={...initial,blocked:[],occupied_nights:[],no_checkin:['2026-12-04'],no_checkout:['2026-12-04']};
 popup.destroy=()=>{};popupWindow.VRDatepicker.applyAvailability(popupInput,spanning);
 const bundle=require(input.bundlePath),plugin=new bundle.LockPlugin();
 plugin.options={...plugin.options,...popup.opts.LockPlugin,minDate:null};
 plugin.picker={datePicked:[new bundle.DateTime('2026-12-03')]};
 const classes=[];plugin.onView({detail:{view:'CalendarDay',date:new bundle.DateTime('2026-12-06'),target:{classList:{add:value=>classes.push(value)}}}});
 assert.deepEqual(classes,[],'actual bundled LockPlugin permits spanning interior arrival/departure restrictions');
 const nativeInput=new Element();nativeInput.dataset.vrDatepicker='range-blocked';nativeInput.classList.contains=()=>false;
 popupWindow.VRDatepicker.attach(nativeInput);assert.equal(popup.opts.LockPlugin.inseparable,true,'native picker preserves inseparable behavior');
 process.stdout.write('calendar runtime passed');
})().catch(error=>{console.error(error);process.exit(1);});
JS;
        $process = new Process(['node', '-e', $harness]);
        $process->setInput(json_encode(['source' => $source, 'widget' => file_get_contents(base_path('../js/pms-widget.js')), 'popup' => file_get_contents(base_path('../front/js/vr-datepicker.js')), 'bundlePath' => base_path('../easepick/easepick.umd.min.js')]));
        $process->setTimeout(10);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertSame('calendar runtime passed', $process->getOutput());
    }
}
