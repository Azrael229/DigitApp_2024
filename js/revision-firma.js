'use strict';
// Solicita una firma nueva del responsable para una revisión administrativa.
window.DigitAppRevisionFirma = function () {
    return new Promise(resolve => {
        const dialog=document.createElement('dialog');
        dialog.className='os-signature-dialog';
        dialog.innerHTML='<form><h2 class="h5">Nueva versión</h2><label class="form-label">Responsable del cambio</label><input name="nombre" class="form-control" required maxlength="200"><label class="form-label mt-2">Motivo</label><textarea name="motivo" class="form-control" required maxlength="500"></textarea><p class="mt-2">Firma del responsable</p><canvas class="os-signature-pad"></canvas><div class="d-flex gap-2 mt-3"><button type="button" data-clear class="btn btn-secondary">Borrar</button><button type="button" data-cancel class="btn btn-secondary">Cancelar</button><button class="btn btn-primary">Guardar versión</button></div></form>';
        document.body.append(dialog); dialog.showModal();
        const canvas=dialog.querySelector('canvas');
        const ratio=Math.min(devicePixelRatio || 1,2);
        const rect=canvas.getBoundingClientRect();
        canvas.width=rect.width*ratio; canvas.height=rect.height*ratio;
        canvas.getContext('2d').scale(ratio,ratio);
        const pad=new SignaturePad(canvas);
        let result=null;
        dialog.querySelector('[data-clear]').onclick=()=>pad.clear();
        dialog.querySelector('[data-cancel]').onclick=()=>dialog.close();
        dialog.querySelector('form').onsubmit=event=>{
            event.preventDefault();
            if (pad.isEmpty()) { DigitAppFeedback.message('Dibuja la firma del responsable.'); return; }
            const f=event.currentTarget;
            result={nombre_responsable:f.elements.nombre.value.trim(),motivo_revision:f.elements.motivo.value.trim(),firma_responsable:pad.toDataURL()};
            dialog.close();
        };
        dialog.onclose=()=>{ dialog.remove(); resolve(result); };
    });
};
