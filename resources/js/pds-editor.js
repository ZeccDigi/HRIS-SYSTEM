const tabs = { personal:'personal', family:'family', children:'family', education:'education', eligibility:'eligibility', work_experience:'work', voluntary:'voluntary', training:'training', others:'otherinfo', references:'otherinfo', questionnaire:'declaration', gov_id:'declaration' };
const pathFor = name => name.replaceAll('[', '.').replaceAll(']', '');
const numeric = /(?:monthly_salary|number_of_hours|height_m|weight_kg|rating|salary_schedule_year|is_gov_service|q\d+(?:_[abc])?)$/;
const normal = (key, value) => {
    if (typeof value === 'boolean') return value ? '1' : '0';
    let text = String(value ?? '').trim();
    if (/^n\/?a$/i.test(text)) return '';
    if (/(?:umid_no|pagibig_id_no|philhealth_no|sss_no|tin_no|philsys_no|mobile_no|telephone_no)$/.test(key) && /^[+\d\s().-]+$/.test(text)) return text.replace(/[^+\d]/g, '');
    if (numeric.test(key) && text !== '' && Number.isFinite(Number(text.replaceAll(',', '')))) return String(Number(text.replaceAll(',', '')));
    if (/^\d{4}-\d{2}-\d{2}T/.test(text)) return text.slice(0,10);
    return text;
};
window.pdsEditor = {
    mount(root, state) {
        const configNode=document.getElementById('pds-editor-config');
        const form=root.querySelector('#pds-data-fields') ?? root.querySelector('.pds-form-body');
        if (!configNode || !form) return;
        const config=JSON.parse(configNode.textContent);
        const pending=new Set((config.pendingFields??[]).map(pathFor).filter(key=>!key.split('.').some(part=>part.startsWith('_'))));
        const read=()=>{
            const values={};
            form.querySelectorAll('input[name],select[name],textarea[name]').forEach(el=>{
                if (['hidden','file'].includes(el.type) || ((el.type==='radio'||el.type==='checkbox')&&!el.checked)) return;
                const key=pathFor(el.name);if(tabs[key.split('.')[0]])values[key]=el.value;
            });return values;
        };
        const hasErrors=Boolean(config.errors?.length);
        const initial=read();let queued=false;
        const refresh=()=>{
            const values=read(), dirty=new Set();
            for(const key of new Set([...Object.keys(initial),...Object.keys(values),...(hasErrors?Object.keys(config.approved??{}):[])])){
                const prefix=key.split('.')[0];
                if(!tabs[prefix])continue;
                const baseline=(hasErrors||pending.has(key))?config.approved?.[key]:initial[key];
                const rowPrefix=key.slice(0,key.lastIndexOf('.')+1);
                if ((key.endsWith('.is_gov_service') || (prefix==='others'&&key.endsWith('.type'))) && !Object.keys(values).some(k=>k.startsWith(rowPrefix)&&k!==key&&normal(k,values[k])!==''))continue;
                if(normal(key,values[key])!==normal(key,baseline))dirty.add(tabs[prefix]);
            }
            for(const tab of config.uploadTabs??[]){
                if([...pending].some(key=>tab==='personal'?key==='pds_photo':tab==='declaration'?key.includes('signature'):key.startsWith('training.')&&key.includes('attachment')))dirty.add(tab);
            }
            form.querySelectorAll('input[type="file"]').forEach(el=>{if(el.files?.length)dirty.add(el.name==='pds_photo'?'personal':el.name==='pds_signature'?'declaration':'training');});
            root.querySelectorAll('nav[aria-label="PDS sections"] button').forEach(button=>{
                const tab=button.getAttribute('@click')?.match(/tab = '([^']+)'/)?.[1];
                let dot=button.querySelector('[data-pds-change-dot]');
                if(!dot){dot=document.createElement('span');dot.dataset.pdsChangeDot='1';dot.className='ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-red-500 align-middle';dot.setAttribute('role','img');dot.setAttribute('aria-label','Section has changes');button.append(dot);}
                dot.hidden=!dirty.has(tab);dot.style.display=dirty.has(tab)?'inline-block':'none';
            });
        };
        const queue=()=>{if(queued)return;queued=true;queueMicrotask(()=>{queued=false;refresh();});};
        form.addEventListener('input',queue);form.addEventListener('change',queue);
        new MutationObserver(records=>{if(records.some(r=>r.type==='attributes'||[...r.addedNodes].some(n=>n.nodeType===1&&(n.matches?.('tr,input,select,textarea')||n.querySelector?.('input[name]')))))queue();}).observe(form,{childList:true,subtree:true,attributes:true,attributeFilter:['name']});
        if(config.errors?.length)state.tab=tabs[config.errors[0].split('.')[0]]??'declaration';
        refresh();
    }
};
