<?php

// REQ-SEED: console messages of the synthetic data generator (development and test environments only).
return [
    'guard' => [
        'environment' => 'The synthetic data generator does not run in the “:environment” environment. Allowed environments: :allowed.',
        'non_synthetic' => 'There are :count school(s) not marked as synthetic: :slugs. The generator writes nothing while they exist.',
    ],
];
