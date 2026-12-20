#!/bin/bash

echo Based on https://wiki.fogproject.org/wiki/index.php/Troubleshooting_a_multicast

echo


echo Clearing mysql table multicastSessions and multicastSessionsAssoc ...
sudo mysql fog << EOF
truncate table multicastSessions;
truncate table multicastSessionsAssoc;
EOF

sleep 1

sudo service FOGMulticastManager stop
echo FOGMulticastManager stopped
sleep 1
echo Killing udp-sender processes ...
sudo killall udp-sender
sleep 0.5
sudo killall udp-sender
sleep 0.5
sudo killall udp-sender
sleep 0.5
sudo service FOGMulticastManager start
echo FOGMulticastManager started

echo Clearing mysql table multicastSessions and multicastSessionsAssoc ...
sudo mysql fog << EOF
truncate table multicastSessions;
truncate table multicastSessionsAssoc;
EOF
echo Done
