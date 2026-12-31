# Site vitrine INNOVPOINTAGE : pages statiques (Astro) servies par Nginx.
FROM node:24-alpine AS build
WORKDIR /build
ENV ASTRO_TELEMETRY_DISABLED=1
COPY site/package.json site/package-lock.json ./
RUN npm ci --no-audit --no-fund --loglevel=error
COPY site/ ./
# Adresse publique du site et adresse de l'application, écrites dans les pages à la construction.
ARG SITE_DOMAIN=""
ARG APP_DOMAIN=""
RUN SITE_URL="${SITE_DOMAIN:+https://$SITE_DOMAIN}" PUBLIC_APP_URL="${APP_DOMAIN:+https://$APP_DOMAIN}" npm run build

FROM nginx:1.30-alpine
COPY infrastructure/docker/site/nginx.conf /etc/nginx/conf.d/default.conf
COPY infrastructure/docker/site/securite.conf /etc/nginx/securite.conf
COPY --from=build /build/dist /usr/share/nginx/html
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s CMD wget -q --spider http://127.0.0.1/ || exit 1
