<?php

namespace App\Mail;

use App\Models\DepotPartage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** DEP-01 T3 : lien parent. Aucune donnée d'enfant dans l'objet ; le corps ne cite que le cours, et les dates pour un stage. */
class DepotLienMail extends Mailable
{
    public readonly string $ecole;

    public readonly ?string $contact;

    public readonly string $objet;

    public function __construct(
        public readonly string $lien,
        public readonly string $expiration,
        public readonly int $nbFichiers,
        public readonly ?string $contexte,
    ) {
        $this->ecole = (string) config('logiscool.ecole.nom');
        $this->contact = config('logiscool.ecole.contact') ?: null;
        $this->objet = 'Les créations de votre enfant — '.$this->ecole;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->objet,
            replyTo: $this->contact ? [new Address($this->contact)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.depot.lien', text: 'mail.depot.lien-text');
    }

    /** Complément de « Suite … » : « au stage « Scratch, du 17 au 21 août 2026 » » ou « au cours « Scratch » ». */
    public static function contexte(DepotPartage $partage): ?string
    {
        if ($partage->classe->isStage()) {
            $stage = self::descriptionStage($partage);

            return $stage ? "au stage « $stage »" : null;
        }

        // Cours à l'année : on cite les cours des périodes d'où viennent les fichiers partagés, sinon ceux de la classe.
        $periodes = $partage->fichiers()->with('espace.session')->get()->map(fn ($f) => $f->espace->session?->classe_periode_id)->filter()->unique();
        $titres = $partage->classe->periodesActives()->with('cours')->get()
            ->when($periodes->isNotEmpty(), fn ($c) => $c->whereIn('id', $periodes))
            ->map->titre()->filter()->unique();

        return $titres->isEmpty() ? null : 'au cours « '.$titres->implode(' » et « ').' »';
    }

    /** « Scratch, du 17 au 21 août 2026 » à partir du cours et des séances du stage. */
    private static function descriptionStage(DepotPartage $partage): ?string
    {
        $classe = $partage->classe;
        $cours = $classe->periodes()->with('cours')->first()?->titre();
        $debut = $classe->sessionsActives()->min('date');
        $fin = $classe->sessionsActives()->max('date');
        if ($debut === null) {
            return $cours;
        }

        $d = \Illuminate\Support\Carbon::parse($debut)->locale('fr');
        $f = \Illuminate\Support\Carbon::parse($fin)->locale('fr');
        $dates = match (true) {
            $d->isSameDay($f) => $d->isoFormat('D MMMM YYYY'),
            $d->isSameMonth($f) => 'du '.$d->isoFormat('D').' au '.$f->isoFormat('D MMMM YYYY'),
            default => 'du '.$d->isoFormat('D MMMM').' au '.$f->isoFormat('D MMMM YYYY'),
        };

        return $cours ? "$cours, $dates" : $dates;
    }
}
