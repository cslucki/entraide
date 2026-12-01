{{-- TASK-1923 C10 (demande Cyril, 01/12) — l'aperçu du modèle pendant la
     saisie : Aperçu / Code simple / HTML complet. Variables interpolées avec
     celles de l'administrateur, comme `EmailerService::sendFromTemplate()`
     les interpole pour chaque destinataire. Le modèle part sans habillage
     (`Mail::html()`) : les deux codes sont le même. Aucun envoi. --}}
<div data-admin-email-template-preview>
    <p class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.html_preview_title') }}</p>
    <p class="mt-1 text-sm text-gray-700 dark:text-gray-300" data-email-template-preview-subject></p>
    <x-admin.email-code-tabs :identiques="true" height="480px" />
</div>
<script>
    (function () {
        var racine = document.querySelector('[data-admin-email-template-preview]');
        var contenu = document.getElementById('content_html');
        var sujet = document.getElementById('subject');
        var cadre = racine.querySelector('[data-email-frame]');
        var simple = racine.querySelector('[data-email-code-simple]');
        var complet = racine.querySelector('[data-email-code-full]');
        var objet = racine.querySelector('[data-email-template-preview-subject]');
        var minuteur = null;

        var rendre = function () {
            if (contenu.value.trim() === '') {
                cadre.srcdoc = ''; simple.textContent = ''; complet.textContent = ''; objet.textContent = '';
                return;
            }
            fetch(@json(route('admin.email-templates.preview')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify({ content: contenu.value, subject: sujet ? sujet.value : '' }),
            })
                .then(function (reponse) { return reponse.ok ? reponse.json() : null; })
                .then(function (donnees) {
                    if (!donnees) { return; }
                    objet.textContent = donnees.subject;
                    cadre.srcdoc = donnees.html;
                    simple.textContent = donnees.html;
                    complet.textContent = donnees.html;
                });
        };
        var plusTard = function () { clearTimeout(minuteur); minuteur = setTimeout(rendre, 400); };

        contenu.addEventListener('input', plusTard);
        if (sujet) { sujet.addEventListener('input', plusTard); }
        rendre();
    })();
</script>
