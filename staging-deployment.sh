#!/bin/bash

# Define variables for your image and container
image_name="gateman-staging"
container_name="gateman-staging"
dockerfile_path="./supervisor/Dockerfile"
volume_source="./"
absolute_path=$(cd "$volume_source" && pwd)
volume_target="/var/www/html"
network_name=gateman

# Build the Docker image from the specified Dockerfile
docker build -t "$image_name" -f "$dockerfile_path" .

# Check if the image was built successfully
if [ $? -eq 0 ]; then
  echo "Gateman-Staging Image built successfully: $image_name"

  # Run container from the image with volume mounting
  docker run -d --name "$container_name" -p 7868:80 -v "$absolute_path:$volume_target" "$image_name"

  #create network
  docker network create "$network_name"
  #add container to network
  docker network connect "$network_name" "$container_name"
  
  # Check if the container is running
  if [ $? -eq 0 ]; then
    echo "Gateman-Staging is running: $container_name"
  else
    echo "Failed to run the Gateman-Staging Image."
  fi
else
  echo "Failed to build the Gateman-Staging image."
fi