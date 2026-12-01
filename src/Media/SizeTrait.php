<?php
namespace Pyncer\Snyppet\Content\Media;

trait SizeTrait
{
    protected function getSizeModels(
        int $filterId,
        int $imageWidth,
        int $imageHeight,
    ): array
    {
        $sizeMapper = new SizeMapper($connection);
        $result = $sizeMapper->selectAllByFilterId($filterId);

        if ($imageScale === ImageScale::DOWN) {
            $sizeModels = [];

            $closest = null;
            $closestDistance = PHP_INT_MAX;
            $nextLarger = null;
            $nextLargerDistance = PHP_INT_MAX;

            foreach ($result as $sizeModel) {
                $width = $sizeModel->getWidth();
                $height = $sizeModel->getHeight();

                $distance = abs($width - $imageWidth) + abs($height - $imageHeight);

                if ($distance < $closestDistance) {
                    $closestDistance = $distance;
                    $closest = $sizeModel;
                }

                if ($width <= $imageWidth && $height <= $imageHeight) {
                    $sizeModels[] = $sizeModel;
                } elseif ($width > $imageWidth || $height > $imageHeight) {
                    if ($distance < $nextLargerDistance) {
                        $nextLargerDistance = $distance;
                        $nextLarger = $sizeModel;
                    }
                }
            }

            if ($nextLarger !== null &&
                !in_array($nextLarger, $sizeModels, true)
            ) {
                $sizeModels[] = $nextLarger;
            }

            if ($sizeModels === [] && $closest !== null) {
                $sizeModels[] = $closest;
            }
        } elseif ($imageScale === ImageScale::UP) {
            $sizeModels = [];
            $closest = null;
            $closestDistance = PHP_INT_MAX;
            $nextSmaller = null;
            $nextSmallerDistance = PHP_INT_MAX;

            foreach ($result as $sizeModel) {
                $width = $sizeModel->getWidth();
                $height = $sizeModel->getHeight();

                $distance = abs($width - $imageWidth) + abs($height - $imageHeight);

                if ($distance < $closestDistance) {
                    $closestDistance = $distance;
                    $closest = $sizeModel;
                }

                if ($width >= $imageWidth && $height >= $imageHeight) {
                    $sizeModels[] = $sizeModel;
                } elseif ($width < $imageWidth || $height < $imageHeight) {
                    if ($distance < $nextSmallerDistance) {
                        $nextSmallerDistance = $distance;
                        $nextSmaller = $sizeModel;
                    }
                }
            }

            if ($nextSmaller !== null &&
                !in_array($nextSmaller, $sizeModels, true)
            ) {
                $sizeModels[] = $nextSmaller;
            }

            if ($sizeModels === [] && $closest !== null) {
                $sizeModels[] = $closest;
            }
        } else {
            $sizeModels = iterator_to_array($result);
        }

        return $sizeModels;
    }
}
