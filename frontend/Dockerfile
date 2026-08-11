# syntax=docker/dockerfile:1

FROM node:26-alpine AS deps

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts


FROM node:26-alpine AS build

WORKDIR /app
COPY --from=deps /app/node_modules ./node_modules
COPY . .

# The build only needs the API to exist at runtime, not now: the page is
# rendered per request (cache: "no-store"), so nothing here calls it.
RUN npm run build


FROM node:26-alpine AS runtime

WORKDIR /app
ENV NODE_ENV=production \
    PORT=3000 \
    # Without this the standalone server binds to the container's own hostname,
    # which works from outside and refuses connections from inside — so the
    # healthcheck fails while the app is perfectly fine.
    HOSTNAME=0.0.0.0 \
    API_URL=http://backend:8000

COPY --from=build /app/.next/standalone ./
COPY --from=build /app/.next/static ./.next/static
COPY --from=build /app/public ./public

# node:alpine ships an unprivileged user; nothing here needs root.
USER node

EXPOSE 3000

HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=5 \
    CMD wget -qO- http://127.0.0.1:3000/ >/dev/null || exit 1

CMD ["node", "server.js"]
