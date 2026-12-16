#!/usr/bin/env node
// Fetches the pinned oasdiff binary into its cache, so nothing that compares
// specs, the JS tests among it, downloads it on the way.
import { oasdiffBinary } from './oasdiff.mjs';

console.log(oasdiffBinary());
