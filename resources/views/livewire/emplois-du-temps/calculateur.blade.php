{{-- Rien d'affiché : tant que le calcul est en cours, le navigateur redemande une tranche dès que la précédente est finie. --}}
<div hidden x-data="{
    actif: true,
    async init() {
        while (this.actif) {
            let encore = false;
            try {
                encore = await this.$wire.avancer();
            } catch (erreur) {
                encore = false;
            }
            if (! this.actif) return;
            this.$wire.$dispatch('edt-calcul-avance');
            if (! encore) return;
            await new Promise((suite) => setTimeout(suite, 1000));
        }
    },
    destroy() {
        this.actif = false;
    },
}"></div>
