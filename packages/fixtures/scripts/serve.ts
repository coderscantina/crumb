/** Runs the fixture server until stopped. */
import { deployments } from "../src/fixtures.ts";
import { startFixtureServer } from "../src/server.ts";

const server = await startFixtureServer({ port: Number(process.env.PORT ?? 4400) });
for (const { host } of deployments) console.log(server.url(`http://${host}/`));
