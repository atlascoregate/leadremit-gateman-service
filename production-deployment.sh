#!/bin/bash

# Define variables for your image and container
image_name="gateman-production"
container_name="gateman-production"
dockerfile_path="./supervisor/Dockerfile"
volume_source="./"
absolute_path=$(cd "$volume_source" && pwd)
volume_target="/var/www/html"
network_name=gateman-network

# Build the Docker image from the specified Dockerfile
docker build -t "$image_name" -f "$dockerfile_path" .

# Check if the image was built successfully
if [ $? -eq 0 ]; then
  echo "Gateman-Production Image built successfully: $image_name"

  # Run container from the image with volume mounting
  docker run -d --name "$container_name" -p 8983:80 -v "$absolute_path:$volume_target" "$image_name"

  #create network
  docker network create "$network_name"
  #add container to network
  docker network connect "$network_name" "$container_name"
  
  # Check if the container is running
  if [ $? -eq 0 ]; then
    echo "Gateman-Production is running: $container_name"
  else
    echo "Failed to run the Gateman-Production Image."
  fi
else
  echo "Failed to build the Gateman-Production image."
fi