{{-- Page de désinscription de la lettre (app/lettre.php) : même habillage que les pages légales de la page d'attente,
     sans en-tête ni menu. $titre, $texte ; $confirmer : affiche le bouton qui désinscrit ; $action : adresse du formulaire. --}}
<!doctype html>
<html @php(language_attributes())>
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php(wp_head())

    @vite(['resources/css/app.css', 'resources/js/app.js'])
  </head>

  <body @php(body_class())>
    @php(wp_body_open())

    <div class="attente-cadre">
    <div class="attente attente-legale">
      <header class="attente-haut conteneur">
        <a class="attente-logo" href="{{ home_url('/') }}" rel="home">
          <img src="{{ App\image('logo-univers-sensoriel-clair.webp') }}" alt="{{ App\texte('marque') }}" width="1452" height="716">
        </a>
      </header>

      <main class="attente-texte conteneur" id="main">
        <h1>{{ $titre }}</h1>
        <p>{{ $texte }}</p>
        @if ($confirmer)
          <form method="post" action="{{ $action }}">
            <button type="submit" class="bouton bouton-clair">Me désinscrire</button>
          </form>
        @endif
        <p><a class="lien-or" href="{{ home_url('/') }}">{!! App\icone('fleche', 18, 'attente-retour') !!} Retour au site</a></p>
      </main>

      <footer class="attente-pied conteneur">
        <p>{{ App\texte('pied_copyright') }} · Site réalisé par <a href="https://hassan-ndam.com" rel="noopener" target="_blank">hassan-ndam.com</a></p>
      </footer>
    </div>
    </div>

    @php(wp_footer())
  </body>
</html>
