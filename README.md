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

## Qualite

Tests de l'API :

```bash
docker compose run --rm api bin/phpunit
```

Les autres commandes (analyse statique, architecture, mutation, e2e) seront ajoutees avec les taches suivantes.
