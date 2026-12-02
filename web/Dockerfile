FROM node:22-alpine

RUN npm install -g pnpm@10.28.0

# Made by hand and handed to the node user. Docker's older builder creates
# a WORKDIR as root even after USER, which would leave it unwritable.
RUN mkdir -p /home/node/app && chown node:node /home/node/app
WORKDIR /home/node/app
USER node

COPY --chown=node:node package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile

COPY --chown=node:node . .

# Shown in the dashboard and in "Powered by". Fixed when the image is built.
ARG NEXT_PUBLIC_PLATFORM_NAME="Sociel Bar"
ENV NEXT_PUBLIC_PLATFORM_NAME=$NEXT_PUBLIC_PLATFORM_NAME \
    NEXT_TELEMETRY_DISABLED=1

RUN pnpm build

ENV NODE_ENV=production
EXPOSE 3000
CMD ["pnpm", "start", "-H", "0.0.0.0", "-p", "3000"]
