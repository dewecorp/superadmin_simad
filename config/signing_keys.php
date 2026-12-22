<?php

// Canonical public keys shared by every Superadmin deployment and SIMAD
// installation. Private keys stay in storage/keys (never committed) and MUST
// match these public keys. This file pins the keys so an instance cannot
// silently generate a different keypair and publish releases that other
// installations reject.
return array (
  'simad-release-v1' => 'YYN7bpaquxu1N47uDhqQ3YgHQbn1lV5vRPSSSdWXgZ0=',
  'simad-license-v1' => 'jslHHl0xePs/u9Gck7Eglvkq11uFaoqPP6k/4cvj9vs=',
);
