# jean-marius.fr

Site vitrine d'un architecte freelance. Monorepo :

- `api/` : API REST Symfony 7.4 (PHP 8.4, FrankenPHP), modules DDD `src/<Module>/{Domain,Application,Infrastructure}`
- `web/` : front Next.js (ajoute plus tard)

## Prerequis

- Docker (Compose v2+)

Aucune installation locale de PHP ou Node n'est necessaire.

## Demarrage

```bash
cp .env.example .env   # optionnel : des valeurs de developpement par defaut existent
docker compose up
```

- API : http://localhost:8080 (sante : `curl localhost:8080/api/health` renvoie `{"status":"ok"}`)
- PostgreSQL 17 : `localhost:5432`

Si le port 5432 est deja pris sur votre machine : `DB_PORT=5433 docker compose up`.

### Dependances PHP

Les dependances sont installees a la construction de l'image et conservees dans le volume nomme `api_vendor`. Apres une modification de `composer.lock`, les rafraichir avec :

```bash
docker compose run --rm api composer install
# ou, depuis zero
docker compose build api && docker compose down && docker volume rm <projet>_api_vendor
```

### Production

L'image `prod` (`docker build --target prod api`) n'embarque pas `api/.env`. `APP_SECRET` et `DATABASE_URL` **doivent** etre injectes en variables d'environnement reelles ; s'ils manquent, l'application refuse de demarrer au lieu d'utiliser des valeurs de developpement.

## Qualite

Tests de l'API :

```bash
docker compose run --rm api bin/phpunit
```

Les autres commandes (analyse statique, architecture, mutation, e2e) seront ajoutees avec les taches suivantes.
