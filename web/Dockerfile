# Image de base épinglée par digest (tag node:24-alpine du 2026-12-13), même digest pour base et prod.
# Pas de mise à jour des paquets dans l'image : on monte le digest pour prendre les correctifs (Trivy).
FROM node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS base
ENV PNPM_HOME=/pnpm
ENV PATH=$PNPM_HOME:$PATH
RUN corepack enable
WORKDIR /app

# ---- dev : sources montees en volume par compose ----
FROM base AS dev
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile
COPY . .
EXPOSE 3000
CMD ["pnpm", "dev", "--hostname", "0.0.0.0", "--port", "3000"]

# ---- deps : dependances figees pour le build ----
FROM base AS deps
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile

# ---- build ----
FROM base AS build
COPY --from=deps /app/node_modules ./node_modules
COPY . .
ENV NEXT_TELEMETRY_DISABLED=1
RUN pnpm build

# ---- prod : image standalone, utilisateur non root ----
FROM node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS prod
WORKDIR /app
ENV NODE_ENV=production \
    NEXT_TELEMETRY_DISABLED=1 \
    PORT=3000 \
    HOSTNAME=0.0.0.0
# npm, corepack et yarn (livres avec l'image de base) ne servent pas a executer server.js :
# on les retire pour ne pas embarquer leurs dependances (node-tar, etc.).
RUN rm -rf /usr/local/lib/node_modules /usr/local/bin/npm /usr/local/bin/npx /usr/local/bin/corepack \
    /usr/local/bin/yarn /usr/local/bin/yarnpkg /opt/yarn-*
RUN addgroup -S nodeapp && adduser -S nodeapp -G nodeapp
COPY --from=build --chown=nodeapp:nodeapp /app/.next/standalone ./
COPY --from=build --chown=nodeapp:nodeapp /app/.next/static ./.next/static
COPY --from=build --chown=nodeapp:nodeapp /app/public ./public
USER nodeapp
EXPOSE 3000
# robots.txt : route légère qui ne dépend pas de l'API (le front reste sain pendant un redémarrage de
# l'API). wget est celui de busybox, présent dans l'image alpine ; 127.0.0.1 car localhost peut viser ::1.
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=5 \
    CMD ["wget", "-q", "-O", "/dev/null", "http://127.0.0.1:3000/robots.txt"]
CMD ["node", "server.js"]
